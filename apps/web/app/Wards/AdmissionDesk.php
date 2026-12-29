<?php

declare(strict_types=1);

namespace App\Wards;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Patients\Patient;
use App\Refusal;
use App\Updates\Updates;

/**
 * Taking somebody in: what the medical aid said, who this is, and the band.
 * Nothing here stops a bed or care. The program shows what is missing, and a person decides.
 */
final readonly class AdmissionDesk
{
    public const string UPDATE = 'admissions';

    public function __construct(private WardRules $rules, private WardBook $book, private Updates $updates, private ActivityLog $log) {}

    public function on(Centre $centre): bool
    {
        return $this->book->on($centre) && $this->updates->has(self::UPDATE, $centre);
    }

    /** One for each planned day, and the same one for the stay that it becomes. */
    public function open(?string $plan, ?string $stay): Admission
    {
        return $this->book->alone(function () use ($plan, $stay): Admission {
            if ($stay !== null) {
                Stay::query()->findOrFail($stay);
                $plan = StayPlan::query()->where('stay_id', $stay)->value('id');
            } else {
                $of = StayPlan::query()->findOrFail($plan);
                $of->state === 'off' && throw new Refusal('This day was called off.');
                $stay = $of->stay_id;
            }

            $known = Admission::query()->where(fn ($q) => $q->when($plan !== null, fn ($q) => $q->orWhere('plan_id', $plan))->when($stay !== null, fn ($q) => $q->orWhere('stay_id', $stay)))->first() ?? new Admission;
            $known->fill(['plan_id' => $plan, 'stay_id' => $stay])->save();

            return $known;
        });
    }

    /** @param  array{state: string, number: ?string, until: ?string, days: ?int, who: ?string, words: ?string, place?: ?string}  $said */
    public function permission(string $id, array $said, string $key, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $said, $key, $me): void {
            $of = Admission::query()->findOrFail($id);

            if (StayPermission::query()->where('key', $key)->exists()) {
                return;
            }

            $said['state'] === 'asked' || $said['who'] !== null || $said['number'] !== null || throw new Refusal('Write the number, or who said it. Else nobody can prove it later.');
            $yes = in_array($said['state'], ['yes', 'part'], true);
            StayPermission::create(['admission_id' => $of->id, 'state' => $said['state'], 'number' => $said['number'], 'until_day' => $yes ? $said['until'] : null, 'days' => $yes ? $said['days'] : null, 'said_by' => $said['who'], 'words' => $said['words'], 'place' => $yes ? ($said['place'] ?? null) : null, 'made_by' => $me->id, 'key' => $key]);
            $this->say('admission.permission', $of, $me, ['answer' => mb_strtolower($this->rules->permissions[$said['state']])]);
        });
    }

    /**
     * Look who this is, and make the band. Two things have to fit: the name, the birth date, or a paper with a photo.
     * The birth date is typed as it was said. The program compares it, so nobody can just nod.
     *
     * A refusal would take back what is written down, so a birth date that does not fit gives null.
     *
     * @param  array{unknown: bool, name: bool, born: ?string, document: ?string, told: string, words: ?string, why: ?string}  $said
     */
    public function band(string $id, array $said, string $key, StaffMember $me): ?StayBand
    {
        $of = Admission::query()->findOrFail($id);
        $person = $this->patient($of);

        if (! $said['unknown'] && $said['born'] !== null && $said['born'] !== $person->birth_date) {
            $this->say('admission.not_fitting', $of, $me);

            return null;
        }

        return $this->book->alone(function () use ($of, $said, $key, $me): StayBand {
            $known = StayCheck::query()->where('key', $key)->first();

            if ($known !== null) {
                return StayBand::query()->where('check_id', $known->id)->sole();
            }

            $stay = $of->refresh()->stay_id === null ? null : Stay::query()->findOrFail($of->stay_id);
            $stay !== null && in_array($stay->state, ['asked', 'in'], true) || throw new Refusal($stay === null ? 'This person is not here yet. A band is made when the person stands in front of you.' : 'This stay is over.');
            $fits = (int) $said['name'] + (int) ($said['born'] !== null) + (int) ($said['document'] !== null);
            $said['unknown'] || $fits >= 2 || throw new Refusal('Two things have to fit: the name, the birth date, or a paper with a photo.');
            $said['told'] === 'patient' || $said['words'] !== null || throw new Refusal($said['unknown'] ? 'Write how others can recognise this person.' : 'Write who told you.');
            $old = StayBand::query()->where('stay_id', $stay->id)->whereNull('ended_at')->first();
            $old === null || $said['why'] !== null || throw new Refusal('This person has a band. Write why there is a new one.');
            $old?->update(['ended_at' => now(), 'ended_by' => $me->id, 'end_words' => $said['why']]);
            $check = StayCheck::create(['stay_id' => $stay->id, 'known' => ! $said['unknown'], 'name_said' => ! $said['unknown'] && $said['name'], 'born_said' => ! $said['unknown'] && $said['born'] !== null, 'document' => $said['unknown'] ? null : $said['document'], 'told_by' => $said['told'], 'words' => $said['words'], 'checked_by' => $me->id, 'key' => $key]);
            $band = StayBand::create(['stay_id' => $stay->id, 'check_id' => $check->id, 'known' => $check->known, 'code' => $this->code(), 'made_by' => $me->id]);
            $this->say($check->known ? 'admission.band' : 'admission.band_unknown', $of, $me);

            return $band;
        });
    }

    /** From the band to the person. Null: an old band. That is a danger, because somebody wears the wrong one, or two. */
    public function find(string $code, StaffMember $me): ?Admission
    {
        $band = StayBand::query()->where('code', (string) preg_replace('/\D/', '', $code))->first() ?? throw new Refusal('No band has this code. Type all ten numbers, or look for the name.');
        $of = $this->open(null, $band->stay_id);

        if ($band->ended_at !== null) {
            $this->say('admission.old_band', $of, $me);

            return null;
        }

        in_array(Stay::query()->findOrFail($band->stay_id)->state, ['asked', 'in'], true) || throw new Refusal('This stay is over. Take the band off.');

        return $of;
    }

    public function patient(Admission $of): Patient
    {
        $id = $of->stay_id !== null ? Stay::query()->findOrFail($of->stay_id)->patient_id : StayPlan::query()->findOrFail($of->plan_id)->patient_id;

        return Patient::query()->withoutGlobalScope('real')->findOrFail($id);
    }

    /** @param  array<string, string>  $more */
    public function say(string $action, Admission $of, StaffMember $me, array $more = []): void
    {
        $person = $this->patient($of);
        $this->log->centre($me, $action, ['person' => $person->name(), ...$more], patientId: $person->id);
    }

    /** Ten numbers by chance. The first is never 0, because some scanners drop it. */
    private function code(): string
    {
        do {
            $code = (string) random_int(1_000_000_000, 9_999_999_999);
        } while (StayBand::query()->where('code', $code)->exists());

        return $code;
    }

    /** @return ?array{state: string, late: bool} The newest answer. Late: the day or the days are over */
    public static function stands(?StayPermission $last, ?Stay $stay, Country $country): ?array
    {
        if ($last === null) {
            return null;
        }

        $day = $stay?->in_at === null ? 0 : (int) $stay->in_at->copy()->setTimezone($country->timezone)->startOfDay()->diffInDays($country->today()) + 1;
        $over = $stay !== null && ! in_array($stay->state, ['asked', 'in'], true);

        return ['state' => $last->state, 'late' => ! $over && (($last->until_day !== null && $last->until_day < $country->today()->toDateString()) || ($last->days !== null && $day > $last->days))];
    }
}
