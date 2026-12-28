<?php

declare(strict_types=1);

namespace App\Prices;

use App\Country\Country;
use InvalidArgumentException;

/** Money is always whole cents. Never decimals. */
final class Money
{
    private const int MOST = 100_000_000;

    /** Reads what people type: 520, R 520, 1 520,50 or 1520.50. Where nobody uses cents, whole amounts only. */
    public static function parse(string $typed): int
    {
        $here = Country::here();
        $plain = str_ireplace($here->sign, '', preg_replace('/\s/u', '', $typed) ?? '');
        $below = $here->format['decimals'] === 0 ? '' : '(?:[.,]([0-9]{1,2}))?';

        // "1,520" could mean one or one thousand, so it is refused instead of guessed.
        if (preg_match("/^([0-9]{1,7}){$below}$/", $plain, $found) !== 1) {
            throw new InvalidArgumentException($below === '' ? 'Type the amount like 520, without cents.' : 'Type the amount like 520 or 520,50.');
        }

        $cents = (int) $found[1] * 100 + (int) str_pad($found[2] ?? '', 2, '0');

        return $cents <= self::MOST ? $cents : throw new InvalidArgumentException('This amount is too high.');
    }

    /** In the way of the country of this installation. */
    public static function text(int $cents, ?string $sign = null): string
    {
        return Country::here()->money(self::whole($cents), $sign);
    }

    /** Half up to the smallest amount that people can pay. With cents nothing changes. */
    public static function whole(int $cents): int
    {
        $step = Country::here()->step();

        return $step === 1 ? $cents : ($cents < 0 ? -1 : 1) * intdiv(2 * abs($cents) + $step, 2 * $step) * $step;
    }

    /** The VAT inside an amount that already includes it, rounded half up to the smallest amount. */
    public static function vatInside(int $cents, int $basisPoints): int
    {
        $whole = 10_000 + $basisPoints;

        return self::whole(intdiv(2 * $cents * $basisPoints + $whole, 2 * $whole));
    }

    /** Adds a percentage (in hundredths of a percent) and rounds half up to a step, for example to whole R5. */
    public static function raise(int $cents, int $basisPoints, int $step): int
    {
        $top = $cents * (10_000 + $basisPoints);
        $size = 10_000 * $step;

        return self::whole(intdiv(2 * $top + $size, 2 * $size) * $step);
    }
}
