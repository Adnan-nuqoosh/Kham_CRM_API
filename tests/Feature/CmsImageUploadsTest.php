<?php

namespace Tests\\Feature;

use App\\Models\\HomepageSection;
use App\\Models\\Ritual;
use App\\Models\\User;
use Illuminate\\Foundation\\Testing\\RefreshDatabase;
use Illuminate\\Foundation\\Testing\\TestCase;
use Illuminate\\Http\\UploadedFile;
use Illuminate\\Support\\Facades\\Storage;
use Laravel\\Sanctum\\Sanctum;
use Spatie\\Permission\\Models\\Permission;

final class CmsImageUploadsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Permission::findOrCreate('products.manage', 'web');
        $user = User::create([
            'name' => 'CMS Image Tester',
            'email' => 'cms-image-tester@example.test',
            'password' => 'a-test-password-123',
        ]);
        $user->givePermissionTo('products.manage');
        Sanctum::actingAs($user);
        Storage::fake('public');
    }

    public function test_homepage_section_image_upload_replaces_and_removes_managed_image(): void
    {
        $section = HomepageSection::create([
            'key' => 'cms-image-banner',
            'type' => 'banner',
            'title_en' => 'CMS Image Banner',
            'image_url' => 'https://external.example.test/keep-this.jpg',
            'is_published' => false,
        ]);

        $response = $this->post('/api/v1/homepage/sections/'.$section->id.'/image', [
            'image' => UploadedFile::fake()->image('banner.jpg', 1200, 600),
        ])->assertCreated();

        $section->refresh();
        $this->assertStringContainsString('/storage/homepage/sections/'.$section->id.'/', $section->image_url);
        $newPath = ltrim(substr(parse_url($section->image_url, PHP_URL_PATH), strlen('/storage/')), '/');
        Storage::disk('public')->assertExists($newPath);
        $response->assertJsonPath('data.id', $section->id)
            ->assertJsonPath('data.image_url', $section->image_url);

        $this->deleteJson('/api/v1/homepage/sections/'.$section->id.'/image')
            ->assertOk()
            ->assertJsonPath('data.image_url', null);
        Storage::disk('public')->assertMissing($newPath);
        $this->assertNull($section->fresh()->image_url);
    }

    public function test_ritual_image_upload_attaches_to_ritual_and_delete_clears_it(): void
    {
        $ritual = Ritual::create([
            'slug' => 'cms-image-ritual',
            'title' => 'CMS Image Ritual',
            'image_url' => 'https://external.example.test/ritual.jpg',
            'is_published' => false,
            'sort_order' => 0,
        ]);

        $this->post('/api/v1/rituals/'.$ritual->id.'/image', [
            'image' => UploadedFile::fake()->image('ritual.webp', 900, 900),
        ])->assertCreated();

        $ritual->refresh();
        $this->assertStringContainsString('/storage/rituals/'.$ritual->id.'/', $ritual->image_url);
        $path = ltrim(substr(parse_url($ritual->image_url, PHP_URL_PATH), strlen('/storage/')), '/');
        Storage::disk('public')->assertExists($path);

        $this->deleteJson('/api/v1/rituals/'.$ritual->id.'/image')
            ->assertOk()
            ->assertJsonPath('data.image_url', null);
        Storage::disk('public')->assertMissing($path);
        $this->assertNull($ritual->fresh()->image_url);
    }

    public function test_cms_image_upload_rejects_non_image_files(): void
    {
        $section = HomepageSection::create([
            'key' => 'cms-image-invalid',
            'type' => 'banner',
            'title_en' => 'Invalid upload',
            'is_published' => false,
        ]);

        $this->post('/api/v1/homepage/sections/'.$section->id.'/image', [
            'image' => UploadedFile::fake()->create('payload.pdf', 20, 'application/pdf'),
        ])->assertUnprocessable();

        $this->assertNull($section->fresh()->image_url);
    }
}
