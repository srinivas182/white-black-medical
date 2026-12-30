<?php

declare(strict_types=1);

namespace App\HospitalReports;

/**
 * Can the difference be luck? A small ward has more ups and downs than a large one, so a list from best to worst would be unfair.
 * We ask how likely such a number is when the ward were like the whole hospital (Poisson). It says where to look, never who is good.
 */
final class Chance
{
    /** @return 'more'|'less'|'same' */
    public static function of(int $seen, float $expected, float $least): string
    {
        if ($expected <= 0) {
            return 'same';
        }

        return match (true) {
            $seen > $expected && 1 - self::upTo($seen - 1, $expected) < $least => 'more',
            $seen < $expected && self::upTo($seen, $expected) < $least => 'less',
            default => 'same',
        };
    }

    /** The chance of so many or fewer. In logarithms, so that large numbers do not become zero. */
    private static function upTo(int $many, float $expected): float
    {
        $sum = 0.0;
        $log = -$expected;

        for ($k = 0; $k <= $many; $k++) {
            $k > 0 && $log += log($expected) - log($k);
            $sum += exp($log);
        }

        return min(1.0, $sum);
    }
}
