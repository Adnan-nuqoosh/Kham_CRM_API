# KHAM Cairo catalog import and barcodes

## What is included

- The source CSV contains all 45 product/variant rows and 34 barcode entries transcribed from `KHAM_NEW_BRANDING All Barcode (2).xlsx`, the complete barcode workbook.
- Each workbook row is imported as a product variant. Rows sharing the same product name and mapped CRM category are grouped under one product.
- Existing products are reused only when the normalized product name and mapped category both match. The importer does not fuzzy-merge similar names or silently merge different sizes/scents.
- \`Unknown\` and empty workbook values become null variant options.
- The optional CSV `barcode` column contains supplied retail EAN-13 values. It is stored in `product_variants.retail_barcode`; blank cells remain null.
- 12-digit UPC-A/GTIN-12 source values are normalized to their EAN-13 representation by adding a leading zero; the existing check digit is retained.
- The supplied workbook currently contains seven duplicate GTIN assignments. The import command rejects duplicates after normalization, and the entire import must be corrected before commit.
- Known conflicts in the complete workbook: Hair Care Shampoo / Intimate Salve Fraise-Lavande; Hair Care Conditioner / Intimate Salve Petals Absolut; Body Oil Rose Vanilla / Intimate Salve Rose Seduction; Body Oil Floral / Intimate Salve Musk Poudre; Bath Moroccan Soap / Intimate Salve Oud Noir; Bath Scrubs / Intimate Salve Woody Spice; Skin Care Cream Woody Spice / Bath Shower Gel.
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

This keeps the latest workbook's product-to-GTIN assignments explicit; an older Intimate Salve-only workbook contains a different set of six values and should not be merged into this complete workbook.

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
