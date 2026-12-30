<?php

declare(strict_types=1);

namespace App\Monitors;

use Illuminate\Support\Carbon;

/** Where nothing came. A gap is a gap: nobody fills it, and no line goes over it. */
final readonly class Gaps
{
    /**
     * @param  list<Carbon>  $times  In order
     * @return list<array{0: Carbon, 1: Carbon}>
     */
    public static function between(Carbon $since, Carbon $till, array $times, int $minutes): array
    {
        $out = [];
        $last = $since;

        foreach ([...$times, $till] as $t) {
            $last->diffInSeconds($t) > $minutes * 60 && $out[] = [$last, $t];
            $last = $t;
        }

        return $out;
    }

    /**
     * Does what was compared with the screen still count? After a long pause somebody else can lie there.
     *
     * @param  list<Carbon>  $times
     */
    public static function sure(?Carbon $sure, Carbon $till, array $times, int $minutes): bool
    {
        return $sure !== null && self::between($sure, $till, array_values(array_filter($times, fn (Carbon $t): bool => $t->gt($sure))), $minutes) === [];
    }

    /** @param  list<array{0: Carbon, 1: Carbon}>  $gaps */
    public static function minutes(array $gaps): int
    {
        return (int) round(array_sum(array_map(fn (array $g): float => $g[0]->diffInSeconds($g[1]), $gaps)) / 60);
    }
}
