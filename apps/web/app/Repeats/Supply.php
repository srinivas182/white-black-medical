<?php

declare(strict_types=1);

namespace App\Repeats;

use App\Country\Country;
use App\Scripts\Dispensing;
use Illuminate\Support\Carbon;

/** When the next pack is due. Only from the days that the doctor wrote: the program never works out how long a pack lasts. */
final readonly class Supply
{
    /**
     * @param  array{quantity: int, times: int, every?: ?int, ...}  $item
     * @param  iterable<Dispensing>  $given  Oldest first
     * @return ?string Null: nobody can say, or nothing is left
     */
    public static function due(array $item, iterable $given, Country $country): ?string
    {
        $every = $item['every'] ?? null;
        $gone = 0;
        $start = null;

        foreach ($given as $d) {
            // The first part of a pack counts, not the rest that came later.
            $gone % $item['quantity'] === 0 && $start = $d->created_at;
            $gone += (int) $d->details['amount'];
        }

        // A pack that was given only in part: the rest of it is not early.
        return $every === null || $start === null || $gone % $item['quantity'] !== 0 || $gone >= $item['quantity'] * $item['times'] ? null : self::day($start, $country)->addDays((int) $every)->toDateString();
    }

    private static function day(Carbon $at, Country $country): Carbon
    {
        return $at->copy()->setTimezone($country->timezone);
    }
}
