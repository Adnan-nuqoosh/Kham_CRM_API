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

        for ($number = self::FIRST_RESERVED; $number <= self::LAST_RESERVED; $number++) {
            $candidate = (string) $number;
            $alreadyAssigned = ProductVariant::query()
                ->where('manager_barcode', $candidate)
                ->lockForUpdate()
                ->exists();

            if (!$alreadyAssigned) {
                $variant->forceFill(['manager_barcode' => $candidate])->save();
                return $candidate;
            }
        }

        throw ValidationException::withMessages([
            'variants' => ['All five reserved manager barcodes have been assigned. Obtain additional barcode labels before creating another variant.'],
        ]);
    }
}
