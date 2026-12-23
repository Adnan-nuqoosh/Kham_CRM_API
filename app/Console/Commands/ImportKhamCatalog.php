<?php

namespace App\Console\Commands;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\Ean13Barcode;
use InvalidArgumentException;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

final class ImportKhamCatalog extends Command
{
    protected $signature = 'kham:catalog-import
        {file? : CSV file path; defaults to database/data/kham_catalog_products.csv}
        {--category-map= : JSON object mapping Excel sheet names to existing category slugs}
        {--commit : Apply the import; without this option the command only previews}
        {--activate : Mark newly imported products active instead of draft}
        {--create-missing-categories : Create mapped categories that do not exist yet}';

    protected $description = 'Preview or import the KHAM Cairo product catalogue with stable variant barcodes';

    public function handle(): int
    {
        try {
            $path = $this->argument('file') ?: database_path('data/kham_catalog_products.csv');
            if (!is_file($path)) {
                $this->error("CSV file not found: {$path}");

                return self::FAILURE;
            }

            $rows = $this->readRows($path);
            if ($rows === []) {
                $this->error('The CSV file contains no product rows.');

                return self::FAILURE;
            }

            $sources = array_values(array_unique(array_column($rows, 'category')));
            $categoryMap = $this->readCategoryMap();
            $targets = $this->resolveCategoryTargets($sources, $categoryMap);

            if ($targets === null) {
                return self::FAILURE;
            }

            if (!$this->option('commit')) {
                $this->preview($rows, $targets);

                return self::SUCCESS;
            }

            $this->importRows($rows, $targets);

            return self::SUCCESS;
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
    }

    /**
     * @return array<int, array{category:string,product:string,capacity:?string,scent:?string,color:?string,collection:?string,retail_barcode:?string}>
     */
    private function readRows(string $path): array
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException("Unable to open CSV file: {$path}");
        }

        try {
            $headers = fgetcsv($handle, 0, ',', '"', '\\');
            if ($headers === false) {
                throw new RuntimeException('The CSV file is empty.');
            }

            $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $headers[0]);
            $headerMap = [];
            foreach ($headers as $index => $header) {
                $headerMap[Str::lower(trim((string) $header))] = $index;
            }

            $required = ['category', 'product', 'capacity', 'scent', 'color', 'collection'];
            foreach ($required as $column) {
                if (!array_key_exists($column, $headerMap)) {
                    throw new RuntimeException("Missing required CSV column: {$column}");
                }
            }

            $barcodeColumn = $headerMap['barcode'] ?? null;
            $rows = [];
            $seenRetailBarcodes = [];
            $line = 1;
            while (($values = fgetcsv($handle, 0, ',', '"', '\\')) !== false) {
                $line++;
                if (count($values) === 1 && trim((string) $values[0]) === '') {
                    continue;
                }

                $row = [];
                foreach ($required as $column) {
                    $value = trim((string) ($values[$headerMap[$column]] ?? ''));
                    $row[$column] = $value === '' || Str::lower($value) === 'unknown'
                        ? null
                        : $value;
                }

                $barcode = $barcodeColumn === null
                    ? ''
                    : trim((string) ($values[$barcodeColumn] ?? ''));
                $barcode = $barcode === '' || Str::lower($barcode) === 'unknown'
                    ? null
                    : $barcode;

                if ($barcode !== null) {
                    try {
                        $barcode = Ean13Barcode::normalize($barcode);
                    } catch (InvalidArgumentException $exception) {
                        throw new RuntimeException(
                            "CSV line {$line} has an invalid GTIN-12/UPC-A or EAN-13 retail barcode.",
                            0,
                            $exception
                        );
                    }
                    if (isset($seenRetailBarcodes[$barcode])) {
                        throw new RuntimeException("Retail barcode {$barcode} appears more than once in the CSV.");
                    }
                    $seenRetailBarcodes[$barcode] = true;
                }

                $row['retail_barcode'] = $barcode;

                if (!$row['category'] || !$row['product']) {
                    throw new RuntimeException("CSV line {$line} must include category and product.");
                }

                $rows[] = $row;
            }

            return $rows;
        } finally {
            fclose($handle);
        }
    }

    /**
     * @return array<string, string>
     */
    private function readCategoryMap(): array
    {
        $raw = trim((string) $this->option('category-map'));
        if ($raw === '') {
            $this->error('A category map is required. Map each Excel sheet name to a CRM category slug using --category-map.');

            return [];
        }

        $map = json_decode($raw, true);
        if (!is_array($map)) {
            throw new RuntimeException('--category-map must be a valid JSON object.');
        }

        return $map;
    }

    /**
     * @param array<int, string> $sources
     * @param array<string, string> $map
     * @return array<string, array{slug:string,category:?Category}>|null
     */
    private function resolveCategoryTargets(array $sources, array $map): ?array
    {
        $targets = [];
        $errors = [];

        foreach ($sources as $source) {
            $target = trim((string) ($map[$source] ?? ''));
            if ($target === '') {
                $errors[] = "No mapping provided for Excel sheet: {$source}";
                continue;
            }

            $slug = Str::slug($target);
            $category = Category::query()->where('slug', $slug)->first();

            if (!$category && !$this->option('create-missing-categories')) {
                $errors[] = "CRM category '{$slug}' does not exist (source sheet: {$source}).";
                continue;
            }

            $targets[$source] = ['slug' => $slug, 'category' => $category];
        }

        if ($errors !== []) {
            foreach ($errors as $error) {
                $this->error($error);
            }
            $this->line('Use --create-missing-categories only after the category names and mapping have been approved.');

            return null;
        }

        return $targets;
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     * @param array<string, array{slug:string,category:?Category}> $targets
     */
    private function preview(array $rows, array $targets): void
    {
        $productPlans = [];
        $variantPlans = [];

        foreach ($rows as $row) {
            $target = $targets[$row['category']];
            $category = $target['category'];
            $groupKey = $target['slug'] . '|' . Str::lower($row['product']);

            if (!array_key_exists($groupKey, $productPlans)) {
                $existingProduct = $category
                    ? $this->findProduct($category, $row['product'])
                    : null;
                $productPlans[$groupKey] = $existingProduct ? 'existing' : 'new';
            }

            $sku = $this->makeSku($target['slug'], $row);
            $existingVariant = ProductVariant::query()->where('sku', $sku)->first();
            $this->assertRetailBarcodeAssignment($row['retail_barcode'] ?? null, $existingVariant, "CSV row for SKU {$sku}");

            if ($existingVariant && $category && isset($productPlans[$groupKey])) {
                $existingProduct = $this->findProduct($category, $row['product']);
                if ($existingProduct && $existingVariant->product_id !== $existingProduct->id) {
                    throw new RuntimeException("SKU {$sku} already belongs to a different product.");
                }
            }

            $variantPlans[$sku] = $existingVariant ? 'existing' : 'new';
        }

        $newProducts = count(array_filter($productPlans, fn ($status) => $status === 'new'));
        $existingProducts = count($productPlans) - $newProducts;
        $newVariants = count(array_filter($variantPlans, fn ($status) => $status === 'new'));
        $existingVariants = count($variantPlans) - $newVariants;

        $this->info('DRY RUN — no database records were changed.');
        $this->table(
            ['Metric', 'Count'],
            [
                ['Source rows', count($rows)],
                ['Product groups to create', $newProducts],
                ['Existing product groups to reuse', $existingProducts],
                ['Variants to create', $newVariants],
                ['Existing variants to reuse', $existingVariants],
                ['Categories to create', count(array_filter($targets, fn ($target) => $target['category'] === null))],
            ]
        );
        $this->line('Products remain draft by default. No images, prices, or stock quantities are imported.');
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     * @param array<string, array{slug:string,category:?Category}> $targets
     */
    private function importRows(array $rows, array $targets): void
    {
        $createdProducts = 0;
        $reusedProducts = 0;
        $createdVariants = 0;
        $reusedVariants = 0;

        DB::transaction(function () use (
            $rows,
            $targets,
            &$createdProducts,
            &$reusedProducts,
            &$createdVariants,
            &$reusedVariants
        ): void {
            $categoriesBySource = [];
            $categoriesBySlug = [];

            foreach ($targets as $source => $target) {
                $slug = $target['slug'];

                if (!isset($categoriesBySlug[$slug])) {
                    $category = $target['category'] ?: Category::query()->firstOrCreate(
                        ['slug' => $slug],
                        [
                            'name' => Str::headline($slug),
                            'sort_order' => ((int) Category::query()->max('sort_order')) + 1,
                            'is_active' => true,
                        ]
                    );
                    $categoriesBySlug[$slug] = $category;
                }

                $categoriesBySource[$source] = $categoriesBySlug[$slug];
            }

            $productsByGroup = [];

            foreach ($rows as $row) {
                $category = $categoriesBySource[$row['category']];
                $groupKey = $category->id . '|' . Str::lower($row['product']);

                if (!isset($productsByGroup[$groupKey])) {
                    $product = $this->findProduct($category, $row['product']);

                    if (!$product) {
                        $slug = Str::slug($category->slug . '-' . $row['product']);
                        $slugCollision = Product::query()->where('slug', $slug)->exists();

                        if ($slugCollision) {
                            $slug .= '-' . substr(hash('sha256', $groupKey), 0, 8);
                        }

                        $product = Product::query()->create([
                            'category_id' => $category->id,
                            'name' => $row['product'],
                            'slug' => $slug,
                            'status' => $this->option('activate') ? 'active' : 'draft',
                            'track_inventory' => true,
                            'metadata' => [
                                'catalog_import_source' => 'KHAM_NEW_BRANDING',
                                'source_category' => $row['category'],
                            ],
                        ]);
                        $createdProducts++;
                    } else {
                        $reusedProducts++;
                        if ($this->option('activate') && $product->status->value !== 'active') {
                            $product->update(['status' => 'active']);
                        }
                    }

                    $productsByGroup[$groupKey] = $product;
                }

                $product = $productsByGroup[$groupKey];
                $sku = $this->makeSku($category->slug, $row);
                $variant = ProductVariant::query()->where('sku', $sku)->first();

                if ($variant && $variant->product_id !== $product->id) {
                    throw new RuntimeException("SKU {$sku} already belongs to product ID {$variant->product_id}.");
                }

                $this->assertRetailBarcodeAssignment($row['retail_barcode'] ?? null, $variant, "SKU {$sku}");

                $attributes = [
                    'title' => $this->variantTitle($row),
                    'option_values' => [
                        'capacity' => $row['capacity'],
                        'scent' => $row['scent'],
                        'color' => $row['color'],
                        'collection' => $row['collection'],
                        'source_category' => $row['category'],
                    ],
                    'weight_grams' => $this->weightInGrams($row['capacity']),
                    'retail_barcode' => $row['retail_barcode'] ?? $variant?->retail_barcode,
                    'is_active' => true,
                ];

                if (!$variant) {
                    $variant = $product->variants()->create(array_merge(
                        ['sku' => $sku],
                        $attributes
                    ));
                    $createdVariants++;
                } else {
                    $variant->update($attributes);
                    $reusedVariants++;
                }

                $variant->ensureBarcode();
            }
        });

        $this->info('Catalogue import completed.');
        $this->table(
            ['Metric', 'Count'],
            [
                ['Products created', $createdProducts],
                ['Existing products reused', $reusedProducts],
                ['Variants created', $createdVariants],
                ['Existing variants reused', $reusedVariants],
            ]
        );
        $this->line('Internal Code 128 barcodes are preserved; supplied EAN-13 values are stored separately as retail barcodes. No images, prices, or stock quantities were changed.');
    }

    private function assertRetailBarcodeAssignment(?string $retailBarcode, ?ProductVariant $variant, string $context): void
    {
        if ($retailBarcode === null || $retailBarcode === '') {
            return;
        }

        if (!Ean13Barcode::isValid($retailBarcode)) {
            throw new RuntimeException("{$context} has an invalid EAN-13 retail barcode.");
        }

        if ($variant && filled($variant->retail_barcode)
            && !hash_equals((string) $variant->retail_barcode, $retailBarcode)) {
            throw new RuntimeException("{$context} would replace an existing retail barcode. Existing labels are preserved; reconcile it manually.");
        }

        $owner = ProductVariant::query()->where('retail_barcode', $retailBarcode)->first();
        if ($owner && (!$variant || $owner->id !== $variant->id)) {
            throw new RuntimeException("Retail barcode {$retailBarcode} is already assigned to variant ID {$owner->id}.");
        }
    }

    private function findProduct(Category $category, string $name): ?Product
    {
        return Product::query()
            ->where('category_id', $category->id)
            ->whereRaw('LOWER(name) = ?', [Str::lower($name)])
            ->first();
    }

    /**
     * @param array<string, mixed> $row
     */
    private function makeSku(string $categorySlug, array $row): string
    {
        $parts = array_filter([
            $categorySlug,
            $row['product'],
            $row['capacity'],
            $row['scent'],
            $row['color'],
            $row['collection'],
        ], fn ($value) => filled($value));

        $sku = 'KHAM-' . Str::upper(Str::slug(implode('-', $parts)));

        if (strlen($sku) > 100) {
            $sku = substr($sku, 0, 89) . '-' . substr(hash('sha256', $sku), 0, 10);
        }

        return $sku;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function variantTitle(array $row): string
    {
        $parts = array_filter([$row['capacity'], $row['scent']], fn ($value) => filled($value));

        return $parts === [] ? 'Standard' : implode(' / ', $parts);
    }

    private function weightInGrams(?string $capacity): ?int
    {
        if ($capacity && preg_match('/^\s*(\d+)\s*g\s*$/i', $capacity, $matches)) {
            return (int) $matches[1];
        }

        return null;
    }
}
