<?php

declare(strict_types=1);

namespace App\WardPilot;

use App\Care\CareBook;
use App\Care\VitalSigns;
use App\Country\Country;
use App\MedicineRound\MedicineGive;
use App\StayMedicines\StayMedicine;
use App\Wards\AllergyWords;
use App\Wards\Stay;
use Illuminate\Support\Carbon;

/**
 * What stands in our chart for one day: measurements, medicines and allergies. Read, never written.
 *
 * @phpstan-import-type Item from ChartCompare
 */
final readonly class OurChart
{
    public function __construct(private PilotRules $rules) {}

    /** @return list<Item> */
    public function of(Stay $stay, string $day, Country $country): array
    {
        $from = Carbon::parse($day, $country->timezone);
        $until = $from->copy()->addDay();
        $out = [];
        $sets = VitalSigns::query()->whereIn('patient_id', CareBook::files($stay->patient))->where('taken_at', '>=', $from->copy()->utc())->where('taken_at', '<', $until->copy()->utc())->orderBy('taken_at')->orderBy('id')->get();
        // A line that was corrected later does not count. The correction may stand on another day.
        $old = VitalSigns::query()->whereIn('corrects_id', $sets->modelKeys())->pluck('corrects_id')->flip();

        foreach ($sets as $set) {
            foreach ($old->has($set->id) ? [] : $set->values as $key => $value) {
                // Whether somebody is awake, and extra oxygen, is written in other words in each system. A person compares it.
                in_array($key, ['awake', 'air', 'pregnant'], true) || $out[] = ['kind' => $key, 'words' => '', 'value' => (string) $value, 'at' => $set->taken_at->getTimestamp()];
            }
        }

        $gives = MedicineGive::query()->where('stay_id', $stay->id)->whereNull('undone_at')->where('kind', '<>', 'later')->where('done_at', '>=', $from->copy()->utc())->where('done_at', '<', $until->copy()->utc())->orderBy('done_at')->orderBy('id')->get();
        $names = StayMedicine::query()->whereIn('id', $gives->pluck('medicine_id'))->get()->keyBy('id');

        foreach ($gives as $g) {
            $d = $names->get($g->medicine_id)?->details;
            $d === null || $out[] = ['kind' => 'given', 'words' => trim("{$d['name']} {$d['strength']}"), 'value' => $this->rules->given[$g->kind] ?? $g->kind, 'at' => $g->done_at?->getTimestamp()];
        }

        foreach (AllergyWords::of(collect([$stay]), $country)[$stay->id] ?? [] as $a) {
            $out[] = ['kind' => 'allergy', 'words' => $a['words'], 'value' => '', 'at' => null];
        }

        return $out;
    }
}
