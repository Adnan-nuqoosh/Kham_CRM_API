<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Give every existing variant without a barcode a stable Code 128 payload.
     */
    public function up(): void
    {
        DB::table('product_variants')
            ->where(function ($query): void {
                $query->whereNull('barcode')->orWhere('barcode', '');
            })
            ->orderBy('id')
            ->chunkById(200, function ($variants): void {
                foreach ($variants as $variant) {
                    $base = 'KHAM' . str_pad((string) $variant->id, 8, '0', STR_PAD_LEFT);
                    $candidate = $base;
                    $suffix = 1;

                    while (DB::table('product_variants')
                        ->where('barcode', $candidate)
                        ->where('id', '<>', $variant->id)
                        ->exists()) {
                        $candidate = $base . '-' . $suffix++;
                    }

                    DB::table('product_variants')
                        ->where('id', $variant->id)
                        ->where(function ($query): void {
                            $query->whereNull('barcode')->orWhere('barcode', '');
                        })
                        ->update(['barcode' => $candidate]);
                }
            });
    }

    /**
     * Intentionally irreversible: generated barcode values may already have
     * been printed and used on physical stock labels.
     */
    public function down(): void
    {
        // Keep assigned barcodes to avoid invalidating labels already in use.
    }
};
