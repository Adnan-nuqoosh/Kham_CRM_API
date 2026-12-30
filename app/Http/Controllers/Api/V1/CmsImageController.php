<?php

namespace App\\Http\\Controllers\\Api\\V1;

use App\\Http\\Controllers\\Controller;
use App\\Models\\HomepageSection;
use App\\Models\\Ritual;
use App\\Support\\ApiResponse;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\Storage;

class CmsImageController extends Controller
{
    public function uploadHomepageSectionImage(Request $request, HomepageSection $section)
    {
        $request->validate([
            'image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
        ]);

        $oldUrl = $section->image_url;
        $path = $request->file('image')->store('homepage/sections/' . $section->id, 'public');

        $section->update([
            'image_url' => Storage::disk('public')->url($path),
        ]);

        $this->deleteManagedFile($oldUrl, ['homepage/sections/', 'homepage/parallax/']);

        return ApiResponse::success(
            $section->fresh(),
            'Homepage section image uploaded.',
            'HOMEPAGE_SECTION_IMAGE_UPLOADED',
            201
        )->header('Cache-Control', 'no-store');
    }

    public function deleteHomepageSectionImage(HomepageSection $section)
    {
        $oldUrl = $section->image_url;
        $section->update(['image_url' => null]);
        $this->deleteManagedFile($oldUrl, ['homepage/sections/', 'homepage/parallax/']);

        return ApiResponse::success(
            $section->fresh(),
            'Homepage section image removed.',
            'HOMEPAGE_SECTION_IMAGE_DELETED'
        )->header('Cache-Control', 'no-store');
    }

    public function uploadRitualImage(Request $request, Ritual $ritual)
    {
        $request->validate([
            'image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
        ]);

        $oldUrl = $ritual->image_url;
        $path = $request->file('image')->store('rituals/' . $ritual->id, 'public');

        $ritual->update([
            'image_url' => Storage::disk('public')->url($path),
        ]);

        $this->deleteManagedFile($oldUrl, ['rituals/']);

        return ApiResponse::success(
            $ritual->fresh(),
            'Ritual image uploaded.',
            'RITUAL_IMAGE_UPLOADED',
            201
        )->header('Cache-Control', 'no-store');
    }

    public function deleteRitualImage(Ritual $ritual)
    {
        $oldUrl = $ritual->image_url;
        $ritual->update(['image_url' => null]);
        $this->deleteManagedFile($oldUrl, ['rituals/']);

        return ApiResponse::success(
            $ritual->fresh(),
            'Ritual image removed.',
            'RITUAL_IMAGE_DELETED'
        )->header('Cache-Control', 'no-store');
    }

    private function deleteManagedFile(?string $url, array $allowedPrefixes): void
    {
        if (!$url) {
            return;
        }

        $path = parse_url($url, PHP_URL_PATH);
        if (!is_string($path) || !str_starts_with($path, '/storage/')) {
            return;
        }

        $relativePath = ltrim(substr($path, strlen('/storage/')), '/');
        foreach ($allowedPrefixes as $prefix) {
            if (str_starts_with($relativePath, $prefix)) {
                Storage::disk('public')->delete($relativePath);
                return;
            }
        }
    }
}
