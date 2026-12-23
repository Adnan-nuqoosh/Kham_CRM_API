<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_variants', function (Blueprint $table): void {
            // Keep the existing barcode column for the internal KHAM Code 128 value.
            // Retail EAN-13 is stored separately so labels already in circulation remain valid.
            $table->string('retail_barcode', 13)->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('product_variants', function (Blueprint $table): void {
            $table->dropUnique(['retail_barcode']);
            $table->dropColumn('retail_barcode');
        });
    }
};
