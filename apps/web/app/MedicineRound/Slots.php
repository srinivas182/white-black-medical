<?php

declare(strict_types=1);

namespace App\MedicineRound;

use App\Country\Country;
use App\StayMedicines\StayMedicine;
use Illuminate\Support\Carbon;

/** The times that a doctor has signed, one by one. */
final readonly class Slots
{
    /**
     * Never before the line was signed, and never after it was stopped.
     *
     * @return list<Carbon> In UTC, the oldest first
     */
    public static function of(StayMedicine $m, Carbon $from, Carbon $to, Country $country): array
    {
        $h = $m->details['hours'];

        if ($h['kind'] === 'need') {
            return [];
        }

        $out = [];

        for ($day = $from->copy()->setTimezone($country->timezone)->startOfDay(); $day->lte($to); $day->addDay()) {
            $on = $day->toDateString();

            if ($on < $m->from_day || ($m->until_day !== null && $on > $m->until_day) || ($h['kind'] === 'once' && $on !== $m->from_day)) {
                continue;
            }

            foreach ($h['at'] as $time) {
                $due = Carbon::parse("{$on} {$time}", $country->timezone)->utc();
                $due->gte($from) && $due->lte($to) && $due->gte($m->created_at) && ($m->stopped_at === null || $due->lt($m->stopped_at)) && $out[] = $due;
            }
        }

        usort($out, fn (Carbon $a, Carbon $b): int => $a <=> $b);

        return $out;
    }
}
