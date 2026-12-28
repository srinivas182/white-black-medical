<?php

declare(strict_types=1);

namespace App\Finance;

use App\Prices\Money;

/** The sums of a share, in whole cents and without a database. The first one is also in packages/domain/src/finance.ts. */
final class ShareMath
{
    /**
     * What a doctor gets of one line: a percent in hundredths, or a fixed amount each time. Never more than there is.
     *
     * @param  array{points?: int, cents?: int}  $rate
     */
    public static function part(int $base, array $rate, int $quantity = 1): int
    {
        $size = abs($base);
        $part = isset($rate['cents']) ? min($size, $rate['cents'] * abs($quantity)) : Money::whole(intdiv(2 * $size * ($rate['points'] ?? 0) + 10_000, 20_000));

        return $base < 0 ? -$part : $part;
    }

    /** How much of a value has come in when this much of the bill is paid. The steps between always add up to the whole. */
    public static function reached(int $value, int $paid, int $total): int
    {
        return $total <= 0 ? 0 : intdiv(2 * $value * max(0, min($paid, $total)) + $total, 2 * $total);
    }

    /** A sum for a month in which the terms changed: by days. */
    public static function days(int $cents, int $days, int $ofDays): int
    {
        $part = intdiv(2 * abs($cents) * $days + $ofDays, 2 * $ofDays);

        return $cents < 0 ? -$part : $part;
    }
}
