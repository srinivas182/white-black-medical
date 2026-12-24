<?php

declare(strict_types=1);

namespace App\Prices;

use InvalidArgumentException;

/** Money is always whole cents. Never decimals. */
final class Money
{
    private const int MOST = 100_000_000;

    /** Reads what people type: 520, R 520, 1 520,50 or 1520.50. */
    public static function parse(string $typed): int
    {
        $plain = preg_replace('/[\sR]/iu', '', $typed) ?? '';

        // "1,520" could mean one or one thousand, so it is refused instead of guessed.
        if (preg_match('/^([0-9]{1,7})(?:[.,]([0-9]{1,2}))?$/', $plain, $found) !== 1) {
            throw new InvalidArgumentException('Type the amount like 520 or 520,50.');
        }

        $cents = (int) $found[1] * 100 + (int) str_pad($found[2] ?? '', 2, '0');

        return $cents <= self::MOST ? $cents : throw new InvalidArgumentException('This amount is too high.');
    }

    public static function text(int $cents, string $sign = 'R'): string
    {
        return $sign.number_format(intdiv($cents, 100), 0, '', ' ').($cents % 100 === 0 ? '' : sprintf(',%02d', $cents % 100));
    }

    /** The VAT inside an amount that already includes it, rounded half up to a cent. */
    public static function vatInside(int $cents, int $basisPoints): int
    {
        $whole = 10_000 + $basisPoints;

        return intdiv(2 * $cents * $basisPoints + $whole, 2 * $whole);
    }

    /** Adds a percentage (in hundredths of a percent) and rounds half up to a step, for example to whole R5. */
    public static function raise(int $cents, int $basisPoints, int $step): int
    {
        $top = $cents * (10_000 + $basisPoints);
        $size = 10_000 * $step;

        return intdiv(2 * $top + $size, 2 * $size) * $step;
    }
}
