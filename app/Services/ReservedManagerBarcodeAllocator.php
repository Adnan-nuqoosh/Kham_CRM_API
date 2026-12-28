<?php

namespace App\Services;

use App\Models\ProductVariant;
use Illuminate\Validation\ValidationException;

final class ReservedManagerBarcodeAllocator
{
    private const FIRST_RESERVED = 200000000046;
    private const LAST_RESERVED = 200000000050;

    public function assignTo(ProductVariant $variant): string
    {
        if (filled($variant->manager_barcode)) {
            return (string) $variant->manager_barcode;
        }

        $assigned = ProductVariant::query()
            ->whereBetween('manager_barcode', [
                (string) self::FIRST_RESERVED,
                (string) self::LAST_RESERVED,
            ])
            ->lockForUpdate()
            ->pluck('manager_barcode')
            ->all();

        $assigned = array_fill_keys($assigned, true);

        for ($number = self::FIRST_RESERVED; $number <= self::LAST_RESERVED; $number++) {
            $candidate = (string) $number;

            if (!isset($assigned[$candidate])) {
                $variant->forceFill(['manager_barcode' => $candidate])->save();

                return $candidate;
            }
        }

        throw ValidationException::withMessages([
            'variants' => ['All five reserved manager barcodes have been assigned. Obtain additional barcode labels before creating another variant.'],
        ]);
    }
}
