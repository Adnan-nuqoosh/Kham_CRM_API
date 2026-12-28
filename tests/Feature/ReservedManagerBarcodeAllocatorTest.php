<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\ReservedManagerBarcodeAllocator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Validation\ValidationException;

final class ReservedManagerBarcodeAllocatorTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_variant_can_receive_the_first_reserved_manager_barcode(): void
    {
        $variant = $this->makeVariant();

        $assigned = app(ReservedManagerBarcodeAllocator::class)->assignTo($variant);

        $this->assertSame('200000000046', $assigned);
        $this->assertSame('200000000046', $variant->fresh()->manager_barcode);
        $this->assertStringStartsWith('KHAM', $variant->fresh()->barcode);
    }

    public function test_reserved_manager_barcodes_are_allocated_in_order_without_reuse(): void
    {
        $allocator = app(ReservedManagerBarcodeAllocator::class);
        $assigned = [];

        for ($i = 0; $i < 5; $i++) {
            $assigned[] = $allocator->assignTo($this->makeVariant());
        }

        $this->assertSame([
            '200000000046',
            '200000000047',
            '200000000048',
            '200000000049',
            '200000000050',
        ], $assigned);

        try {
            $allocator->assignTo($this->makeVariant());
            $this->fail('Expected reserved barcode exhaustion to reject assignment.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('variants', $exception->errors());
        }

        $this->assertDatabaseCount('product_variants', 5);
    }

    private function makeVariant(): ProductVariant
    {
        $category = Category::create([
            'name' => 'Test',
            'slug' => 'test-' . uniqid(),
            'is_active' => true,
        ]);
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Test Product',
            'slug' => 'test-product-' . uniqid(),
            'status' => 'draft',
            'track_inventory' => true,
        ]);

        return $product->variants()->create([
            'sku' => 'TEST-' . strtoupper(uniqid()),
            'title' => 'Standard',
            'is_active' => true,
        ]);
    }
}
