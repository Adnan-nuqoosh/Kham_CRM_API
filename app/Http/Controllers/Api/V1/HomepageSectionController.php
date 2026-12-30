<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\HomepageSection;
use App\Support\ApiResponse;
use App\Support\PaginationMeta;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class HomepageSectionController extends Controller
{
    private const TYPES = ['hero', 'build_your_routine', 'parallax', 'banner', 'featured', 'promotion', 'editorial', 'custom'];

    /**
     * Upload an image for a managed CMS area and return its public URL.
     */
    private function uploadManagedImage(Request $request, string $directory, string $label, string $code)
    {
        $request->validate([
            'image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
        ]);

        $path = $request->file('image')->store($directory, 'public');

        return ApiResponse::success([
            'image_url' => Storage::disk('public')->url($path),
            'path' => $path,
        ], "{$label} image uploaded.", $code, 201)->header('Cache-Control', 'no-store');
    }

    /**
     * Delete only an image uploaded for the matching managed CMS area.
     */
    private function deleteManagedImage(Request $request, string $directory, string $label, string $code)
    {
        $data = $request->validate([
            'image_url' => ['required', 'url', 'max:1000'],
        ]);

        $path = parse_url($data['image_url'], PHP_URL_PATH);
        $prefix = '/storage/' . trim($directory, '/') . '/';

        if (!is_string($path) || !str_starts_with($path, $prefix)) {
            throw ValidationException::withMessages([
                'image_url' => ["Only uploaded {$label} images can be removed here."],
            ]);
        }

        Storage::disk('public')->delete(substr($path, strlen('/storage/')));

        return ApiResponse::success(null, "{$label} image removed.", $code)
            ->header('Cache-Control', 'no-store');
    }

    public function uploadHeroImage(Request $request)
    {
        return $this->uploadManagedImage($request, 'homepage/hero-slides', 'Homepage hero', 'HOMEPAGE_HERO_IMAGE_UPLOADED');
    }

    public function deleteHeroImage(Request $request)
    {
        return $this->deleteManagedImage($request, 'homepage/hero-slides', 'Homepage hero', 'HOMEPAGE_HERO_IMAGE_DELETED');
    }

    public function uploadParallaxImage(Request $request)
    {
        return $this->uploadManagedImage($request, 'homepage/parallax', 'Homepage parallax', 'HOMEPAGE_PARALLAX_IMAGE_UPLOADED');
    }

    public function deleteParallaxImage(Request $request)
    {
        return $this->deleteManagedImage($request, 'homepage/parallax', 'Homepage parallax', 'HOMEPAGE_PARALLAX_IMAGE_DELETED');
    }

    public function uploadRitualImage(Request $request)
    {
        return $this->uploadManagedImage($request, 'rituals', 'Ritual', 'RITUAL_IMAGE_UPLOADED');
    }

    public function deleteRitualImage(Request $request)
    {
        return $this->deleteManagedImage($request, 'rituals', 'Ritual', 'RITUAL_IMAGE_DELETED');
    }

    private function rules(bool $create, ?string $type): array
    {
        $required = $create ? 'required' : 'sometimes';

        $rules = [
            'key' => [$required, 'string', 'max:100', 'regex:/^[a-z0-9][a-z0-9_-]*$/'],
            'type' => [$required, Rule::in(self::TYPES)],
            'title_en' => [$required, 'string', 'max:255'],
            'title_ar' => ['sometimes', 'nullable', 'string', 'max:255'],
            'subtitle_en' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'subtitle_ar' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'image_url' => ['sometimes', 'nullable', 'url', 'max:1000'],
            'link_url' => ['sometimes', 'nullable', 'string', 'max:1000', 'regex:/^(\/(?!\/)|https:\/\/)/'],
            'content' => ['sometimes', 'nullable', 'array'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:1000000'],
            'is_published' => ['sometimes', 'boolean'],
        ];

        if ($type === 'hero') {
            $rules['content'] = [$required, 'array'];
            $rules['content.slides'] = [$create ? 'required' : 'required_with:content', 'array', 'min:1'];
            $rules['content.slides.*.heading_en'] = ['required_with:content.slides', 'string', 'max:255'];
            $rules['content.slides.*.heading_ar'] = ['sometimes', 'nullable', 'string', 'max:255'];
            $rules['content.slides.*.subheading_en'] = ['sometimes', 'nullable', 'string', 'max:5000'];
            $rules['content.slides.*.subheading_ar'] = ['sometimes', 'nullable', 'string', 'max:5000'];
            $rules['content.slides.*.button_text_en'] = ['sometimes', 'nullable', 'string', 'max:100'];
            $rules['content.slides.*.button_text_ar'] = ['sometimes', 'nullable', 'string', 'max:100'];
            $rules['content.slides.*.button_url'] = ['sometimes', 'nullable', 'string', 'max:1000', 'regex:/^(\/(?!\/)|https:\/\/)/'];
            $rules['content.slides.*.background_image_url'] = ['required_with:content.slides', 'url', 'max:1000'];
            $rules['content.slides.*.sort_order'] = ['sometimes', 'integer', 'min:0', 'max:1000000'];
            $rules['content.slides.*.is_published'] = ['sometimes', 'boolean'];
        } elseif ($type === 'build_your_routine') {
            $rules['content'] = [$required, 'array'];
            $rules['content.category_ids'] = [$create ? 'required' : 'required_with:content', 'array', 'min:1'];
            $rules['content.category_ids.*'] = ['required', 'integer', 'distinct', Rule::exists('categories', 'id')->where('is_active', true)];
        } elseif ($type === 'parallax') {
            $rules['content'] = [$required, 'array'];
            $rules['content.body_en'] = ['required_with:content', 'string', 'max:10000'];
            $rules['content.body_ar'] = ['sometimes', 'nullable', 'string', 'max:10000'];
            $rules['image_url'] = [$required, 'url', 'max:1000'];
        }

        return $rules;
    }

    public function publicIndex(Request $request)
    {
        $data = $request->validate(['locale' => ['sometimes', Rule::in(['en', 'ar'])]]);
        $locale = $data['locale'] ?? 'en';

        $sections = HomepageSection::query()
            ->where('is_published', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (HomepageSection $section) => $this->publicSection($section, $locale));

        return ApiResponse::success($sections, 'Homepage sections fetched.', 'HOMEPAGE_SECTIONS')
            ->header('Cache-Control', 'public, max-age=60');
    }

    private function publicSection(HomepageSection $section, string $locale): array
    {
        $content = $section->content ?? [];

        if ($section->type === 'hero') {
            $slides = collect($content['slides'] ?? [])
                ->filter(fn ($slide) => (bool) ($slide['is_published'] ?? true))
                ->sortBy(fn ($slide) => (int) ($slide['sort_order'] ?? 0))
                ->values()
                ->map(fn ($slide) => [
                    'heading' => $locale === 'ar' ? ($slide['heading_ar'] ?? $slide['heading_en'] ?? '') : ($slide['heading_en'] ?? ''),
                    'heading_en' => $slide['heading_en'] ?? '',
                    'heading_ar' => $slide['heading_ar'] ?? null,
                    'subheading' => $locale === 'ar' ? ($slide['subheading_ar'] ?? $slide['subheading_en'] ?? null) : ($slide['subheading_en'] ?? null),
                    'subheading_en' => $slide['subheading_en'] ?? null,
                    'subheading_ar' => $slide['subheading_ar'] ?? null,
                    'button_text' => $locale === 'ar' ? ($slide['button_text_ar'] ?? $slide['button_text_en'] ?? null) : ($slide['button_text_en'] ?? null),
                    'button_text_en' => $slide['button_text_en'] ?? null,
                    'button_text_ar' => $slide['button_text_ar'] ?? null,
                    'button_url' => $slide['button_url'] ?? null,
                    'background_image_url' => $slide['background_image_url'] ?? null,
                    'sort_order' => (int) ($slide['sort_order'] ?? 0),
                ]);

            $content = ['slides' => $slides];
        } elseif ($section->type === 'build_your_routine') {
            $ids = array_values(array_map('intval', $content['category_ids'] ?? []));
            $categories = Category::query()->whereIn('id', $ids)->get()->keyBy('id');
            $ordered = collect($ids)->map(fn ($id) => $categories->get($id))->filter()
                ->map(fn (Category $category) => [
                    'id' => $category->id,
                    'slug' => $category->slug,
                    'name' => $locale === 'ar' ? ($category->name_ar ?: $category->name) : $category->name,
                    'name_en' => $category->name,
                    'name_ar' => $category->name_ar,
                    'image_url' => $category->image_url,
                    'sort_order' => $category->sort_order,
                ])->values();

            $content = ['category_ids' => $ids, 'categories' => $ordered];
        } elseif ($section->type === 'parallax') {
            $content = [
                'body' => $locale === 'ar' ? ($content['body_ar'] ?? $content['body_en'] ?? '') : ($content['body_en'] ?? ''),
                'body_en' => $content['body_en'] ?? '',
                'body_ar' => $content['body_ar'] ?? null,
            ];
        }

        return [
            'id' => $section->id,
            'key' => $section->key,
            'type' => $section->type,
            'title' => $locale === 'ar' ? ($section->title_ar ?: $section->title_en) : $section->title_en,
            'title_en' => $section->title_en,
            'title_ar' => $section->title_ar,
            'subtitle' => $locale === 'ar' ? ($section->subtitle_ar ?: $section->subtitle_en) : $section->subtitle_en,
            'subtitle_en' => $section->subtitle_en,
            'subtitle_ar' => $section->subtitle_ar,
            'image_url' => $section->image_url,
            'link_url' => $section->link_url,
            'content' => $content,
            'sort_order' => $section->sort_order,
        ];
    }

    public function index(Request $request)
    {
        $data = $request->validate(['type' => ['sometimes', Rule::in(self::TYPES)]]);
        $query = HomepageSection::query();
        if (isset($data['type'])) {
            $query->where('type', $data['type']);
        }

        $page = $query->orderBy('sort_order')->orderBy('id')
            ->paginate(PaginationMeta::perPage($request));

        return ApiResponse::success($page->items(), 'Homepage CMS sections fetched.', 'HOMEPAGE_CMS_SECTIONS', 200, PaginationMeta::from($page))
            ->header('Cache-Control', 'no-store');
    }

    public function store(Request $request)
    {
        $type = $request->input('type');
        $data = $request->validate($this->rules(true, is_string($type) ? $type : null));
        $request->validate(['key' => ['unique:homepage_sections,key']]);
        $section = HomepageSection::create($data);

        return ApiResponse::success($section, 'Homepage section created.', 'HOMEPAGE_SECTION_CREATED', 201)
            ->header('Cache-Control', 'no-store');
    }

    public function update(Request $request, HomepageSection $section)
    {
        $type = $request->input('type', $section->type);
        $data = $request->validate($this->rules(false, is_string($type) ? $type : $section->type));
        if (isset($data['key'])) {
            $request->validate(['key' => [Rule::unique('homepage_sections', 'key')->ignore($section->id)]]);
        }
        $section->update($data);

        return ApiResponse::success($section->refresh(), 'Homepage section updated.', 'HOMEPAGE_SECTION_UPDATED')
            ->header('Cache-Control', 'no-store');
    }

    public function destroy(HomepageSection $section)
    {
        $section->delete();

        return ApiResponse::success(null, 'Homepage section deleted.', 'HOMEPAGE_SECTION_DELETED')
            ->header('Cache-Control', 'no-store');
    }
}
