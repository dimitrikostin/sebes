<?php

namespace Tests\Feature;

use App\Support\Amount;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AmountTest extends TestCase
{
    #[DataProvider('results')]
    public function test_result(string $cost, string $rate, ?string $expected): void
    {
        $this->assertSame($expected, Amount::result($cost, $rate));
    }

    public static function results(): array
    {
        return [
            // (10 − 4) / 2 − 10 = −7
            ['10', '4', '7'],
            ['12,5', '3.2', '7.85'],
            ['0', '0', '0'],
            ['0.0001', '0', '0.00005'],
            ['5', '-20', '7.5'],
            ['-5', '1', '2'],
            ['0.1', '0.2', '0.15'],
            ['999999999.9999', '999999999.9999', '999999999.9999'],
            ['abc', '1', null],
            ['1', '', null],
        ];
    }

    public function test_parse(): void
    {
        $this->assertSame('1000.5', Amount::parse(' 1 000,50 '));
        $this->assertSame('0', Amount::parse('-0.0'));
        $this->assertSame('-0.5', Amount::parse('-0.5'));
        foreach (['1.23456', '1e5', '--1', '1.', '.5', "1\n2x", [], null, '9999999999'] as $bad) {
            $this->assertNull(Amount::parse($bad));
        }
    }
}
