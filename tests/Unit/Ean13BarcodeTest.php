<?php

namespace Tests\Unit;

use App\Support\Ean13Barcode;
use PHPUnit\Framework\TestCase;

final class Ean13BarcodeTest extends TestCase
{
    public function test_supplied_kham_ean13_values_have_valid_check_digits(): void
    {
        foreach ([
            '0658606888722',
            '0658606888739',
            '0658606888746',
            '0658606888753',
            '0658606888760',
            '0658606888777',
        ] as $barcode) {
            $this->assertTrue(Ean13Barcode::isValid($barcode), $barcode);
        }
    }

    public function test_invalid_check_digit_and_non_numeric_values_are_rejected(): void
    {
        $this->assertFalse(Ean13Barcode::isValid('0658606888723'));
        $this->assertFalse(Ean13Barcode::isValid('KHAM00000048'));
        $this->assertFalse(Ean13Barcode::isValid('658606888722'));
        $this->assertFalse(Ean13Barcode::isValid('06586068887A2'));
    }

    public function test_gtin12_upc_a_is_normalized_by_prefixing_zero(): void
    {
        $this->assertSame('0619091133926', Ean13Barcode::normalize('619091133926'));
    }

    public function test_valid_ean13_is_preserved_when_normalized(): void
    {
        $this->assertSame('0658606888722', Ean13Barcode::normalize('0658606888722'));
    }

    public function test_invalid_short_barcode_is_rejected_by_normalizer(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Ean13Barcode::normalize('31');
    }

    public function test_check_digit_is_calculated_without_losing_leading_zeroes(): void
    {
        $this->assertSame('2', Ean13Barcode::checkDigit('065860688872'));
    }
}
