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
