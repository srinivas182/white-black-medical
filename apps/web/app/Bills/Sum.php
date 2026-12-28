<?php

declare(strict_types=1);

namespace App\Bills;

use App\Country\Country;
use App\Prices\Money;
use InvalidArgumentException;

/** The sums of a bill, without a database. */
final class Sum
{
    /** Reads "50", "R50" or "10%" and gives cents. The same rule is in packages/domain/src/bill.ts. */
    public static function discount(string $typed, int $total): int
    {
        $typed = trim($typed);

        if ($typed === '') {
            return 0;
        }

        if (preg_match('/^([0-9]{1,3})(?:[.,]([0-9]{1,2}))?\s*%$/', $typed, $found) === 1) {
            $points = (int) $found[1] * 100 + (int) str_pad($found[2] ?? '', 2, '0');
            $cents = Money::whole(intdiv(2 * $total * $points + 10_000, 20_000));
        } else {
            $cents = Money::parse($typed);
        }

        return $cents <= $total ? $cents : throw new InvalidArgumentException('The discount is more than the bill.');
    }

    /**
     * Spreads a discount over the lines by their size. The parts always add up to the whole.
     *
     * @param  list<int>  $amounts
     * @return list<int>
     */
    public static function spread(int $discount, array $amounts): array
    {
        $step = Country::here()->step();

        // Where nobody uses cents, the parts are whole too.
        if ($step > 1 && $discount % $step === 0) {
            return array_map(fn (int $p): int => $p * $step, self::parts(intdiv($discount, $step), $amounts));
        }

        return self::parts($discount, $amounts);
    }

    /**
     * @param  list<int>  $amounts
     * @return list<int>
     */
    private static function parts(int $discount, array $amounts): array
    {
        $total = array_sum($amounts);

        if ($total === 0) {
            return array_map(fn (): int => 0, $amounts);
        }

        $parts = array_map(fn (int $a): int => intdiv($a * $discount, $total), $amounts);
        $rest = array_map(fn (int $a): int => ($a * $discount) % $total, $amounts);
        arsort($rest);

        foreach (array_slice(array_keys($rest), 0, $discount - array_sum($parts)) as $i) {
            $parts[$i]++;
        }

        return array_values($parts);
    }
}
