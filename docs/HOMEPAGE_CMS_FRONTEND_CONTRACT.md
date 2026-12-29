# Homepage CMS — frontend/API contract

The existing homepage CMS stores section-specific configuration in the JSON `content` column. No new database migration is required for the dynamic section types below.

## Admin endpoints

All admin endpoints require a Sanctum CRM token and the existing `products.view` / `products.manage` permissions.

- `GET /api/v1/homepage/sections?type=hero|build_your_routine|parallax` — list sections.
- `POST /api/v1/homepage/sections` — create a section.
- `PATCH /api/v1/homepage/sections/{section}` — update a section.
- `DELETE /api/v1/homepage/sections/{section}` — delete a section.

Common fields: `key`, `type`, `title_en`, `title_ar`, `subtitle_en`, `subtitle_ar`, `image_url`, `link_url`, `sort_order`, `is_published`.

## Hero

Create a `type=hero` section. Store an array at `content.slides`. Each slide is independently editable and can be added, reordered, published/unpublished, or removed by sending the updated array.

Each slide supports:
- `heading_en`, `heading_ar`
- `subheading_en`, `subheading_ar`
- `button_text_en`, `button_text_ar`
- `button_url`
- `background_image_url` (required)
- `sort_order` (optional, defaults to 0)
- `is_published` (optional, defaults to true)

There is no hard-coded slide count. At least one slide is required when creating/updating hero content. Unpublished slides are omitted from the public response.

## Build Your Routine

Create a `type=build_your_routine` section with `content.category_ids`, an ordered array of existing category IDs. The public API resolves these IDs to category objects, preserving the admin's chosen order. The category name is localized, and both `name_en` and `name_ar` are returned.

Example:
```json
{
  "key": "build-your-routine",
  "type": "build_your_routine",
  "content": { "category_ids": [3, 8, 12] },
  "is_published": true
}
```

## Parallax

Create a `type=parallax` section with:
- `title_en`, `title_ar`
- `content.body_en`, `content.body_ar`
- `image_url` (background image)

The API does not expose logo-editing fields. The storefront keeps the brand logo fixed in its frontend design.

## Public endpoint

`GET /api/v1/storefront/homepage?locale=en|ar`

Returns only published sections, ordered by `sort_order` then ID. Each section includes its type, localized title/subtitle, both language values, image/link fields, and type-specific content:

- Hero: `content.slides[]` with localized display fields plus both EN/AR source values.
- Build Your Routine: `content.categories[]` resolved from `category_ids`, in selected order.
- Parallax: `content.body` localized plus `body_en` and `body_ar`; background image is `image_url`.

No product catalogue rows are imported or modified by homepage CMS operations.
