<?php

declare(strict_types=1);

namespace App\HospitalReports;

use App\Centres\Centre;
use App\Country\Country;
use App\Wards\Bed;
use App\Wards\BedTime;
use App\Wards\Ward;
use Illuminate\Support\Facades\DB;

/** Writes down how many beds there were. Each night, inside the centre. A night that was missed stays missing: nobody knows any more how many beds were closed. */
final readonly class Nights
{
    public function __construct(private HospitalReport $report, private HospitalLimits $limits) {}

    public function write(Centre $centre): int
    {
        $country = Country::of($centre->country);
        $now = now($country->timezone);

        if ($now->hour >= $this->limits->nightHours || ! $this->report->on($centre)) {
            return 0;
        }

        $midnight = $country->today()->utc();
        $day = $country->today()->subDay()->toDateString();
        $wards = Ward::query()->where('active', true)->pluck('id');
        $beds = Bed::query()->whereIn('ward_id', $wards)->get(['id', 'ward_id', 'state', 'active']);
        $taken = BedTime::query()->where('from_at', '<=', $midnight)->where(fn ($q) => $q->whereNull('until_at')->orWhere('until_at', '>', $midnight))->pluck('bed_id')->flip();
        $lines = 0;

        foreach ($wards as $ward) {
            $mine = $beds->where('ward_id', $ward);
            $lies = $mine->filter(fn (Bed $b): bool => $taken->has($b->id));
            $open = $mine->filter(fn (Bed $b): bool => $b->active || $taken->has($b->id));

            if ($open->isNotEmpty()) {
                $lines += DB::table('ward_nights')->insertOrIgnore(['centre_id' => $centre->id, 'ward_id' => $ward, 'day' => $day, 'beds' => $open->count(), 'shut' => $open->filter(fn (Bed $b): bool => in_array($b->state, ['repair', 'closed'], true) && ! $taken->has($b->id))->count(), 'taken' => $lies->count(), 'created_at' => now()]);
            }
        }

        return $lines;
    }
}
