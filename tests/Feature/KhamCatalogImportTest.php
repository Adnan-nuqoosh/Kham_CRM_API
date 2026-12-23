<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;

final class KhamCatalogImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_variant_gets_a_stable_code128_payload_when_barcode_is_missing(): void
    {
        $category = Category::create([
            'name' => 'Haircare',
            'slug' => 'haircare',
            'is_active' => true,
        ]);
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Shampoo',
            'slug' => 'haircare-shampoo',
            'status' => 'draft',
            'track_inventory' => true,
        ]);

        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'KHAM-HAIRCARE-SHAMPOO-500-ML',
            'title' => '500 ml',
            'is_active' => true,
        ]);

        $expected = 'KHAM' . str_pad((string) $variant->id, 8, '0', STR_PAD_LEFT);

        $this->assertSame($expected, $variant->fresh()->barcode);
        $this->assertSame($expected, $variant->fresh()->barcode);
    }

    public function test_custom_barcode_is_not_overwritten(): void
    {
        $category = Category::create([
            'name' => 'Skincare',
            'slug' => 'skincare',
            'is_active' => true,
        ]);
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Lotion',
            'slug' => 'skincare-lotion',
            'status' => 'draft',
            'track_inventory' => true,
        ]);

        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'KHAM-SKINCARE-LOTION-200-G',
            'barcode' => 'CUSTOM-001',
            'is_active' => true,
        ]);

        $this->assertSame('CUSTOM-001', $variant->fresh()->barcode);
    }

    public function test_catalog_import_defaults_to_preview_and_does_not_write_products(): void
    {
        Category::create([
            'name' => 'Haircare',
            'slug' => 'haircare',
            'is_active' => true,
        ]);

        $path = $this->makeCsv();

        try {
            $this->artisan('kham:catalog-import', [
                'file' => $path,
                '--category-map' => json_encode(['Hair Care' => 'haircare']),
            ])->assertExitCode(0);

            $this->assertDatabaseCount('products', 0);
            $this->assertDatabaseCount('product_variants', 0);
        } finally {
            @unlink($path);
        }
    }

    public function test_catalog_import_is_idempotent_and_creates_barcode_without_images_prices_or_stock(): void
    {
        Category::create([
            'name' => 'Haircare',
            'slug' => 'haircare',
            'is_active' => true,
        ]);

        $path = $this->makeCsv();

        try {
            $arguments = [
                'file' => $path,
                '--category-map' => json_encode(['Hair Care' => 'haircare']),
                '--commit' => true,
            ];

            $this->artisan('kham:catalog-import', $arguments)->assertExitCode(0);
            $this->artisan('kham:catalog-import', $arguments)->assertExitCode(0);

            $this->assertDatabaseCount('products', 1);
            $this->assertDatabaseCount('product_variants', 2);
            $this->assertDatabaseCount('product_media', 0);
            $this->assertDatabaseCount('product_market_prices', 0);
            $this->assertDatabaseCount('inventory_stocks', 0);

            $variants = ProductVariant::query()->orderBy('id')->get();
            $this->assertCount(2, $variants);
            $this->assertNotEmpty($variants[0]->barcode);
            $this->assertNotEmpty($variants[1]->barcode);
            $this->assertNotSame($variants[0]->barcode, $variants[1]->barcode);
            $this->assertSame('draft', Product::query()->firstOrFail()->status->value);
        } finally {
            @unlink($path);
        }
    }

    public function test_catalog_import_stores_ean13_separately_and_preserves_internal_code128(): void
    {
        Category::create([
            'name' => 'Intimate Salve',
            'slug' => 'intimate-salve',
            'is_active' => true,
        ]);

        $path = tempnam(sys_get_temp_dir(), 'kham-retail-barcode-');
        file_put_contents($path, implode("\n", [
            'category,product,capacity,scent,color,collection,barcode',
            'Intimate Salve,Intimate Salve,50g,Oud Noir,Dark Grey,Main,0658606888722',
        ]) . "\n");

        try {
            $this->artisan('kham:catalog-import', [
                'file' => $path,
                '--category-map' => json_encode(['Intimate Salve' => 'intimate-salve']),
                '--commit' => true,
            ])->assertExitCode(0);

            $variant = ProductVariant::query()->firstOrFail();
            $this->assertSame('0658606888722', $variant->retail_barcode);
            $this->assertMatchesRegularExpression('/^KHAM[0-9]{8}$/', (string) $variant->barcode);
        } finally {
            @unlink($path);
        }
    }

    public function test_catalog_import_rejects_invalid_ean13_before_writing(): void
    {
        Category::create([
            'name' => 'Intimate Salve',
            'slug' => 'intimate-salve',
            'is_active' => true,
        ]);

        $path = tempnam(sys_get_temp_dir(), 'kham-invalid-retail-barcode-');
        file_put_contents($path, implode("\n", [
            'category,product,capacity,scent,color,collection,barcode',
            'Intimate Salve,Intimate Salve,50g,Oud Noir,Dark Grey,Main,0658606888723',
        ]) . "\n");

        try {
            $this->artisan('kham:catalog-import', [
                'file' => $path,
                '--category-map' => json_encode(['Intimate Salve' => 'intimate-salve']),
            ])->assertExitCode(1);

            $this->assertDatabaseCount('products', 0);
            $this->assertDatabaseCount('product_variants', 0);
        } finally {
            @unlink($path);
        }
    }

    public function test_catalog_import_normalizes_upc_a_to_ean13_before_saving(): void
    {
        Category::create([
            'name' => 'Haircare',
            'slug' => 'haircare',
            'is_active' => true,
        ]);

        $path = tempnam(sys_get_temp_dir(), 'kham-upc-ean13-');
        file_put_contents($path, implode("\n", [
            'category,product,capacity,scent,color,collection,barcode',
            'Hair Care,Shampoo,500 ml,Arabian Scent,Black,Main,619091133926',
        ]) . "\n");

        try {
            $this->artisan('kham:catalog-import', [
                'file' => $path,
                '--category-map' => json_encode(['Hair Care' => 'haircare']),
                '--commit' => true,
            ])->assertExitCode(0);

            $variant = ProductVariant::query()->firstOrFail();
            $this->assertSame('0619091133926', $variant->retail_barcode);
        } finally {
            @unlink($path);
        }
    }

    public function test_catalog_import_rejects_duplicate_gtin_after_upc_a_normalization(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'kham-duplicate-gtin-');
        file_put_contents($path, implode("\n", [
            'category,product,capacity,scent,color,collection,barcode',
            'Hair Care,Shampoo,500 ml,Arabian Scent,Black,Main,619091133926',
            'Intimate Salve,Intimate Salve,50g,Fraise - Lavande,Red,Main,0619091133926',
        ]) . "\n");

        try {
            $this->artisan('kham:catalog-import', [
                'file' => $path,
                '--category-map' => json_encode([
                    'Hair Care' => 'haircare',
                    'Intimate Salve' => 'intimate-salve',
                ]),
            ])->assertExitCode(1);

            $this->assertDatabaseCount('products', 0);
            $this->assertDatabaseCount('product_variants', 0);
        } finally {
            @unlink($path);
        }
    }

    private function makeCsv(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'kham-catalog-');
        file_put_contents($path, implode("\n", [
            'category,product,capacity,scent,color,collection',
            'Hair Care,Shampoo,500 ml,Arabian Scent,Black,Main',
            'Hair Care,Shampoo,500 ml,Unscented,White,Seasonal',
        ]) . "\n");

        return $path;
    }
}
