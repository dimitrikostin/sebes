<?php

namespace App\Support;

/** Десятичные числа без float: до 4 знаков после запятой, расчёт на целых. */
final class Amount
{
    private const SCALE = 4;

    /** Привести ввод к виду «12.5» или вернуть null, если это не число. */
    public static function parse(mixed $input): ?string
    {
        if (! is_string($input) && ! is_int($input)) {
            return null;
        }

        $value = str_replace(',', '.', preg_replace('/\s+/u', '', (string) $input) ?? '');

        if (! preg_match('/^-?\d{1,9}(\.\d{1,'.self::SCALE.'})?$/D', $value)) {
            return null;
        }

        return self::format(self::toInt($value), self::SCALE);
    }

    /** |(себес − ставка) / 2 − себес| */
    public static function result(mixed $cost, mixed $rate): ?string
    {
        $cost = self::parse($cost);
        $rate = self::parse($rate);

        if ($cost === null || $rate === null) {
            return null;
        }

        $c = self::toInt($cost);
        $r = self::toInt($rate);

        // Умножение на 10 даёт лишний разряд, поэтому деление на 2 всегда точное.
        return self::format(abs(intdiv(($c - $r) * 10, 2) - $c * 10), self::SCALE + 1);
    }

    private static function toInt(string $value): int
    {
        $negative = str_starts_with($value, '-');
        [$whole, $fraction] = array_pad(explode('.', ltrim($value, '-'), 2), 2, '');
        $int = (int) ($whole.str_pad($fraction, self::SCALE, '0'));

        return $negative ? -$int : $int;
    }

    private static function format(int $value, int $scale): string
    {
        $digits = str_pad((string) abs($value), $scale + 1, '0', STR_PAD_LEFT);
        $text = rtrim(rtrim(substr($digits, 0, -$scale).'.'.substr($digits, -$scale), '0'), '.');

        return $value < 0 ? "-$text" : $text;
    }
}
