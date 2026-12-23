<?php

namespace App\Support;

use InvalidArgumentException;

final class Ean13Barcode
{
    public static function isValid(string $value): bool
    {
        if (!preg_match('/^[0-9]{13}$/D', $value)) {
            return false;
        }

        return self::checkDigit(substr($value, 0, 12)) === $value[12];
    }

    /**
     * Normalize a GTIN-12/UPC-A value to its EAN-13 representation by
     * prefixing the required leading zero. Existing EAN-13 values are kept.
     */
    public static function normalize(string $value): string
    {
        $value = trim($value);

        if (preg_match('/^[0-9]{12}$/D', $value)) {
            $value = '0'.$value;
        }

        if (!self::isValid($value)) {
            throw new InvalidArgumentException('Retail barcode must be a valid GTIN-12 or EAN-13 value.');
        }

        return $value;
    }

    public static function checkDigit(string $firstTwelveDigits): string
    {
        if (!preg_match('/^[0-9]{12}$/D', $firstTwelveDigits)) {
            throw new InvalidArgumentException('EAN-13 check digit requires exactly 12 numeric digits.');
        }

        $sum = 0;

        for ($index = 0; $index < 12; $index++) {
            $weight = $index % 2 === 0 ? 1 : 3;
            $sum += ((int) $firstTwelveDigits[$index]) * $weight;
        }

        return (string) ((10 - ($sum % 10)) % 10);
    }
}
