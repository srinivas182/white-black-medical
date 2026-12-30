<?php

declare(strict_types=1);

namespace App\WardLead;

/** How many nurses a shift needs, only with the numbers of the hospital. Plain functions. */
final readonly class Need
{
    /**
     * Each person takes a part of one nurse. The parts are added, and only the sum is rounded up.
     *
     * @param  array<string, int>  $people  Level, and how many people have it
     * @param  array<string, array<string, int>>  $per  Level, shift, and how many people one nurse looks after
     * @return ?int Null: the hospital has no number for one of these levels in this shift
     */
    public static function of(array $people, array $per, string $shift): ?int
    {
        $sum = 0.0;

        foreach ($people as $level => $many) {
            $each = $per[$level][$shift] ?? 0;

            if ($many > 0 && $each < 1) {
                return null;
            }

            $sum += $many === 0 ? 0 : $many / $each;
        }

        // A third and two thirds are one, not a little more.
        return (int) ceil(round($sum, 6));
    }

    /** The larger number counts: what the ward always needs, or what its people need. Null: nobody has written a number. */
    public static function larger(?int $always, ?int $people): ?int
    {
        return $always === null ? $people : max($always, $people ?? 0);
    }
}
