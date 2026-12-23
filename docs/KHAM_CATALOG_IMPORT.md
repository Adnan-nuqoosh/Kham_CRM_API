# KHAM Cairo catalog import and barcodes

## What is included

- The source CSV in \`database/data/kham_catalog_products.csv\` contains the 45 product/variant rows from the supplied KHAM branding workbook.
- Each workbook row is imported as a product variant. Rows sharing the same product name and mapped CRM category are grouped under one product.
- Existing products are reused only when the normalized product name and mapped category both match. The importer does not fuzzy-merge similar names or silently merge different sizes/scents.
- \`Unknown\` and empty workbook values become null variant options.
- The optional CSV `barcode` column contains supplied retail EAN-13 values. It is stored in `product_variants.retail_barcode`; blank cells remain null.
- Product images, prices, cost prices, and stock quantities are not imported because the workbook does not provide those values.
- Imported products are drafts by default. Use \`--activate\` only after product content and market prices are approved.

## Stable Code 128 payload

Every variant without a barcode receives a persisted value in the format:

\`\`\`
KHAM00000001
KHAM00000002
KHAM00000003
\`\`\`

The value is derived from the variant's database ID and saved once. Existing non-empty barcodes are preserved. The migration backfills existing variants that currently have no barcode. These values are valid alphanumeric payloads for Code 128 rendering by a label generator or scanner.

Retail EAN-13 values are stored separately in `product_variants.retail_barcode`. This keeps existing internal Code 128 labels stable while allowing the six supplied Intimate Salve GTINs to be used on retail packaging. EAN-13 values must be 13 digits with a valid check digit and are unique across variants. An import will not replace a different retail barcode already assigned to a variant.

## Category mapping is deliberately explicit

The workbook sheet names are not all identical to the CRM's existing category names. Before importing, map every source sheet to an approved CRM category slug. For example, map \`Hair Care\` to the existing \`haircare\` slug and \`Skin Care\` to \`skincare\`. Other mappings must be confirmed by the project owner.

If an approved mapping points to a new category slug, add \`--create-missing-categories\`; the command will create that category using a title-cased version of the slug. Do not use this option until the new category has been approved.

## Preview first (default)

The command does not write to the database unless \`--commit\` is supplied.

\`\`\`bash
php artisan kham:catalog-import \
  --category-map='{"Hair Care":"haircare","Skin Care":"skincare"}'
\`\`\`

The example is partial. Include a mapping for all six workbook sheets before running it.

## Apply after the preview is approved

\`\`\`bash
php artisan kham:catalog-import \
  --category-map='{"Deodorants":"<approved-slug>","Hair Care":"haircare","Skin Care":"skincare","Body Oil":"<approved-slug>","Bath":"<approved-slug>","Intimate Salve":"<approved-slug>"}' \
  --commit
\`\`\`

For any new approved category slug, add \`--create-missing-categories\`. Add \`--activate\` only when the products are ready to appear in the active catalogue.

## Safety and idempotency

- Re-running the same import does not create duplicate product groups or variants.
- A generated SKU collision that belongs to a different product stops the transaction.
- Existing custom barcodes are never replaced.
- Existing internal Code 128 values stay in `barcode`; EAN-13 values are searched and returned through `retail_barcode`.
- Barcode search is included in the authenticated CRM product list search, so a scanner that types a barcode into the product search can locate its product.
- Review near-matches such as Hair Mask vs Repair Hair Mask, Body Oil vs Argan Body Oil, Moroccan Soap vs Moroccan Black Soap, and Butter vs Rose & Shea Body Butter before approving the category map/import.
