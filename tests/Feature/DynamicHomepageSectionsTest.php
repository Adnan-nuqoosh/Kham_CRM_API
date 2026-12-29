<?php

namespace Tests\\Feature;

use App\\Models\\Category;
use App\\Models\\HomepageSection;
use Illuminate\\Foundation\\Testing\\RefreshDatabase;
use Illuminate\\Foundation\\Testing\\TestCase;

class DynamicHomepageSectionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_hero_returns_multiple_published_bilingual_slides_in_order(): void
    {
        HomepageSection::create([
            'key' => 'hero-main',
            'type' => 'hero',
            'title_en' => 'Hero',
            'title_ar' => 'الرئيسية',
            'content' => ['slides' => [
                ['heading_en' => 'Second', 'heading_ar' => 'الثاني', 'background_image_url' => 'https://cdn.example.test/2.jpg', 'sort_order' => 2],
                ['heading_en' => 'First', 'heading_ar' => 'الأول', 'background_image_url' => 'https://cdn.example.test/1.jpg', 'sort_order' => 1],
                ['heading_en' => 'Hidden', 'background_image_url' => 'https://cdn.example.test/3.jpg', 'is_published' => false, 'sort_order' => 3],
            ]],
            'is_published' => true,
        ]);

        $this->getJson('/api/v1/storefront/homepage?locale=ar')
            ->assertOk()
            ->assertJsonPath('data.0.type', 'hero')
            ->assertJsonPath('data.0.content.slides.0.heading', 'الأول')
            ->assertJsonPath('data.0.content.slides.1.heading', 'الثاني')
            ->assertJsonCount(2, 'data.0.content.slides');
    }

    public function test_build_your_routine_returns_selected_categories_in_admin_order(): void
    {
        $first = Category::create(['name' => 'Skincare', 'name_ar' => 'العناية بالبشرة', 'slug' => 'skincare', 'is_active' => true]);
        $second = Category::create(['name' => 'Bodycare', 'name_ar' => 'العناية بالجسم', 'slug' => 'bodycare', 'is_active' => true]);

        HomepageSection::create([
            'key' => 'build-your-routine',
            'type' => 'build_your_routine',
            'title_en' => 'Build your routine',
            'content' => ['category_ids' => [$second->id, $first->id]],
            'is_published' => true,
        ]);

        $this->getJson('/api/v1/storefront/homepage?locale=ar')
            ->assertOk()
            ->assertJsonPath('data.0.content.categories.0.id', $second->id)
            ->assertJsonPath('data.0.content.categories.0.name', 'العناية بالجسم')
            ->assertJsonPath('data.0.content.categories.1.id', $first->id);
    }

    public function test_parallax_returns_bilingual_content_and_background_image(): void
    {
        HomepageSection::create([
            'key' => 'brand-parallax',
            'type' => 'parallax',
            'title_en' => 'The house',
            'title_ar' => 'الدار',
            'image_url' => 'https://cdn.example.test/parallax.jpg',
            'content' => ['body_en' => 'Always authentic.', 'body_ar' => 'أصيل دائماً.'],
            'is_published' => true,
        ]);

        $this->getJson('/api/v1/storefront/homepage?locale=ar')
            ->assertOk()
            ->assertJsonPath('data.0.title', 'الدار')
            ->assertJsonPath('data.0.content.body', 'أصيل دائماً.')
            ->assertJsonPath('data.0.content.body_en', 'Always authentic.')
            ->assertJsonPath('data.0.image_url', 'https://cdn.example.test/parallax.jpg');
    }

    public function test_unpublished_homepage_sections_are_not_returned(): void
    {
        HomepageSection::create([
            'key' => 'draft-parallax',
            'type' => 'parallax',
            'title_en' => 'Draft',
            'image_url' => 'https://cdn.example.test/draft.jpg',
            'content' => ['body_en' => 'Draft content'],
            'is_published' => false,
        ]);

        $this->getJson('/api/v1/storefront/homepage')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_admin_create_rejects_unknown_category_ids_for_routine_section(): void
    {
        $user = \\App\\Models\\User::factory()->create();
        $user->givePermissionTo('products.manage');

        $this->actingAs($user, 'sanctum')->postJson('/api/v1/homepage/sections', [
            'key' => 'build-your-routine',
            'type' => 'build_your_routine',
            'content' => ['category_ids' => [999999]],
            'is_published' => true,
        ])->assertUnprocessable()->assertJsonValidationErrors('content.category_ids.0');
    }
}
