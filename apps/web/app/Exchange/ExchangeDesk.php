<?php

declare(strict_types=1);

namespace App\Exchange;

use App\Activity\ActivityLog;
use App\Booking\CareLink;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Patients\Patient;
use App\Refusal;
use App\Start\PracticeGate;
use App\Updates\Updates;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Lets a system in, stops it, and keeps the yes of each patient. Nobody is read without all three: system, patient and kind. */
final readonly class ExchangeDesk
{
    public const string UPDATE = 'exchange';

    public function __construct(private ExchangeRules $rules, private Updates $updates, private ActivityLog $log, private PracticeGate $practice) {}

    public function on(Centre $centre): bool
    {
        return $this->updates->has(self::UPDATE, $centre) && ! $this->practice->isHere();
    }

    /**
     * @param  array{name: string, company: string, why: string, contact: string, kinds: list<string>, until: string, agreed_on: string}  $about
     * @return array{system: ExchangeSystem, key: string} The key is shown once
     */
    public function open(array $about, Centre $centre, StaffMember $me): array
    {
        $today = $this->today($centre);
        ($about['until'] < $today || $about['until'] > Carbon::parse($today)->addMonths($this->rules->number('mostMonths'))->toDateString()) && throw new Refusal('Choose a last day in the next 12 months. After that you decide again.');
        $about['agreed_on'] > $today && throw new Refusal('First sign the agreement with them. Then write down its day.');
        $key = bin2hex(random_bytes(32));
        $system = DB::transaction(function () use ($about, $key, $centre, $me): ExchangeSystem {
            $system = ExchangeSystem::create([...$about, 'key_name' => 'bwm-'.bin2hex(random_bytes(8)), 'key_print' => hash('sha256', $key), 'key_at' => now(), 'made_by' => $me->id]);
            $this->log->centre($me, 'exchange.open', ['name' => $system->name]);
            $this->count($centre);

            return $system;
        });

        return ['system' => $system, 'key' => $key];
    }

    /** The old key stops at once. */
    public function newKey(string $id, Centre $centre, StaffMember $me): string
    {
        $key = bin2hex(random_bytes(32));
        DB::transaction(function () use ($id, $key, $centre, $me): void {
            $system = ExchangeSystem::query()->lockForUpdate()->findOrFail($id);
            $system->now($this->today($centre)) === 'on' || throw new Refusal('This system is stopped. Let it in again as a new one.');
            $system->update(['key_print' => hash('sha256', $key), 'key_at' => now()]);
            $this->log->centre($me, 'exchange.key', ['name' => $system->name]);
        });

        return $key;
    }

    public function stop(string $id, string $why, Centre $centre, StaffMember $me): void
    {
        DB::transaction(function () use ($id, $why, $centre, $me): void {
            $system = ExchangeSystem::query()->lockForUpdate()->findOrFail($id);

            if ($system->state === 'on') {
                $system->update(['state' => 'stopped', 'stopped_at' => now(), 'stopped_why' => $why]);
                $this->log->centre($me, 'exchange.stop', ['name' => $system->name]);
                $this->count($centre);
            }
        });
    }

    /**
     * A yes. A new one takes the place of the old one, and the system gets a new number for this patient.
     *
     * @param  list<string>  $kinds
     */
    public function yes(string $systemId, Patient $patient, array $kinds, string $way, Centre $centre, ?StaffMember $me, ?CareLink $link = null): ExchangeYes
    {
        return DB::transaction(function () use ($systemId, $patient, $kinds, $way, $centre, $me, $link): ExchangeYes {
            $system = ExchangeSystem::query()->lockForUpdate()->findOrFail($systemId);
            $system->now($this->today($centre)) === 'on' || throw new Refusal('This system cannot read here any more.');
            $patient->unchecked && throw new Refusal('First look at the ID of this person. Until then nobody knows whose file it is.');
            $this->rules->tooYoung($patient->birth_date) && throw new Refusal('From 12 to 17 years nothing goes to another system. A lawyer has to say who may say yes.');
            $kinds = array_values(array_intersect($system->kinds, $kinds));
            $kinds === [] && throw new Refusal('Choose at least one thing that they may read.');
            $this->end($system->id, $patient->id, $me === null ? 'patient' : 'centre');
            $yes = ExchangeYes::create(['system_id' => $system->id, 'patient_id' => $patient->id, 'link_id' => $link?->id, 'kinds' => $kinds, 'way' => $way, 'made_by' => $me?->id, 'until' => $system->until]);
            $me === null || $this->log->centre($me, 'exchange.yes', ['name' => $system->name, 'person' => $patient->name()], patientId: $patient->id);

            return $yes;
        });
    }

    public function no(string $systemId, Patient $patient, ?StaffMember $me): bool
    {
        $system = ExchangeSystem::query()->findOrFail($systemId);
        $ended = $this->end($system->id, $patient->id, $me === null ? 'patient' : 'centre');
        $ended && $me !== null && $this->log->centre($me, 'exchange.no', ['name' => $system->name, 'person' => $patient->name()], patientId: $patient->id);

        return $ended;
    }

    /** @return ?string Why nothing of this patient goes out now. Null: it does */
    public function closed(ExchangeYes $yes, ExchangeSystem $system, ?Patient $patient, string $today): ?string
    {
        return match (true) {
            $yes->ended_at !== null, $yes->until < $today => 'no yes', $system->now($today) !== 'on' => 'stopped',
            $patient === null || $patient->unchecked => 'no file', $this->rules->tooYoung($patient->birth_date) => 'young',
            // Said in an account that does not see this file any more, for example after it was deleted.
            $yes->link_id !== null && CareLink::query()->with('person')->where('patient_id', $yes->patient_id)->find($yes->link_id)?->seesAll() !== true => 'no yes',
            default => null,
        };
    }

    public function count(Centre $centre): void
    {
        $many = ExchangeSystem::query()->where('state', 'on')->where('until', '>=', $this->today($centre))->count();
        ExchangeState::query()->updateOrCreate(['for_centre_id' => $centre->id], ['systems' => $many, 'day' => ExchangeState::query()->find($centre->id)->day ?? $this->today($centre)]);
    }

    public function today(Centre $centre): string
    {
        return Country::of($centre->country)->today()->toDateString();
    }

    private function end(string $system, string $patient, string $by): bool
    {
        return ExchangeYes::query()->where(['system_id' => $system, 'patient_id' => $patient])->whereNull('ended_at')->update(['ended_at' => now(), 'ended_by' => $by]) > 0;
    }
}
