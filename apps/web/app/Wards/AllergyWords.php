<?php

declare(strict_types=1);

namespace App\Wards;

use App\Booking\VisitForm;
use App\Country\Country;
use App\Diary\Visit;
use App\Scripts\Prescription;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Allergies in the words of whoever wrote them down. For the paper of the ward, and for the kitchen. */
final class AllergyWords
{
    /**
     * What somebody wrote down, and where. We never say "none": an empty place means that nobody wrote it.
     *
     * @param  Collection<int, Stay>  $stays
     * @return array<string, list<array{words: string, from: string, day: string}>>
     */
    public static function of(Collection $stays, Country $country): array
    {
        $plans = StayPlan::query()->whereIn('stay_id', $stays->pluck('id'))->pluck('stay_id', 'id');
        $found = [];
        $add = function (string $stay, string $words, string $from, Carbon|string $day) use (&$found, $country): void {
            $words = str($words)->squish()->toString();
            $words === '' || in_array(mb_strtolower($words), array_map(fn (array $a): string => mb_strtolower($a['words']), $found[$stay] ?? []), true) || $found[$stay][] = ['words' => $words, 'from' => $from, 'day' => $day instanceof Carbon ? $day->copy()->setTimezone($country->timezone)->toDateString() : $day];
        };

        foreach (StayForm::query()->whereIn('plan_id', $plans->keys())->whereNotNull('filled_at')->get() as $f) {
            $add((string) $plans[$f->plan_id], $f->health['allergies'] ?? '', 'home', $f->filled_at ?? now());
        }

        $of = $stays->mapWithKeys(fn (Stay $s): array => [$s->patient_id => $s->id]);
        $visits = Visit::query()->whereIn('patient_id', $of->keys())->pluck('patient_id', 'id');

        // Per patient the newest one of each kind. An older one can be wrong by now.
        foreach (VisitForm::query()->whereIn('visit_id', $visits->keys())->orderByDesc('updated_at')->orderByDesc('id')->get()->unique(fn (VisitForm $f): string => (string) $visits[$f->visit_id]) as $f) {
            $add((string) $of[$visits[$f->visit_id]], $f->health['allergies'], 'visit', $f->updated_at);
        }

        foreach (Prescription::query()->whereIn('patient_id', $of->keys())->orderByDesc('created_at')->orderByDesc('id')->get(['id', 'centre_id', 'patient_id', 'document', 'day', 'created_at'])->unique('patient_id') as $p) {
            $add((string) $of[$p->patient_id], (string) (json_decode($p->document, true)['allergies'] ?? ''), 'script', $p->day);
        }

        return $found;
    }
}
