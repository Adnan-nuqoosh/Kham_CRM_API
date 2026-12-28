<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;

final class ManagerBarcodeApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Permission::findOrCreate('products.manage', 'web');
        Permission::findOrCreate('products.view', 'web');

        $admin = User::create([
            'name' => 'Barcode API Tester',
            'email' => 'barcode-api-tester@example.test',
            'password' => 'a-test-password-123',
        ]);

        $admin->givePermissionTo([
            'products.manage',
            'products.view',
        ]);

        Sanctum::actingAs($admin);
    }

    private function productPayload(array $variant): array
    {
        return [
            'name' => 'Barcode API Test Product',
            'slug' => 'barcode-api-test-' . uniqid(),
            'status' => 'draft',
            'track_inventory' => true,
            'variants' => [$variant],
        ];
    }

    public function test_product_can_be_created_with_exact_manager_barcode(): void
    {
        $barcode = '200000000001';

        $response = $this->postJson(
            '/api/v1/products',
            $this->productPayload([
                'sku' => 'API-TEST-001',
                'title' => 'Test Variant',
                'manager_barcode' => $barcode,
            ])
        );

        $response->assertCreated();

        $this->assertDatabaseHas('product_variants', [
            'sku' => 'API-TEST-001',
            'manager_barcode' => $barcode,
        ]);

        $variant = ProductVariant::where('sku', 'API-TEST-001')->firstOrFail();

        $this->assertNotEmpty($variant->barcode);
        $this->assertStringStartsWith('KHAM', $variant->barcode);
        $this->assertSame($barcode, $variant->manager_barcode);
    }

    public function test_duplicate_manager_barcode_is_rejected_by_api(): void
    {
        $barcode = '200000000001';

        $product = Product::create([
            'name' => 'Existing Barcode Product',
            'slug' => 'existing-barcode-' . uniqid(),
            'status' => 'draft',
            'track_inventory' => true,
        ]);

        $product->variants()->create([
            'sku' => 'EXISTING-BARCODE-001',
            'title' => 'Existing Variant',
            'manager_barcode' => $barcode,
            'is_active' => true,
        ]);

        $response = $this->postJson(
            '/api/v1/products',
            $this->productPayload([
                'sku' => 'DUPLICATE-BARCODE-001',
                'title' => 'Duplicate Variant',
                'manager_barcode' => $barcode,
            ])
        );

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors('variants.0.manager_barcode');

        $this->assertDatabaseMissing('product_variants', [
            'sku' => 'DUPLICATE-BARCODE-001',
        ]);
    }

    public function test_invalid_manager_barcode_format_is_rejected(): void
    {
        $response = $this->postJson(
            '/api/v1/products',
            $this->productPayload([
                'sku' => 'INVALID-BARCODE-001',
                'title' => 'Invalid Variant',
                'manager_barcode' => '12345ABC',
            ])
        );

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors('variants.0.manager_barcode');

        $this->assertDatabaseMissing('product_variants', [
            'sku' => 'INVALID-BARCODE-001',
        ]);
    }

    public function test_product_search_finds_manager_barcode(): void
    {
        $barcode = '200000000001';

        $product = Product::create([
            'name' => 'Searchable Barcode Product',
            'slug' => 'searchable-barcode-' . uniqid(),
            'status' => 'draft',
            'track_inventory' => true,
        ]);

        $product->variants()->create([
            'sku' => 'SEARCH-BARCODE-001',
            'title' => 'Search Variant',
            'manager_barcode' => $barcode,
            'is_active' => true,
        ]);

        $response = $this->getJson(
            '/api/v1/products?search=' . $barcode
        );

        $response->assertOk();
        $response->assertJsonFragment([
            'manager_barcode' => $barcode,
        ]);
    }
}
