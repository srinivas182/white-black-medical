<?php

declare(strict_types=1);

namespace App\Exchange;

use App\Booking\CareLink;
use App\Booking\LinkedFiles;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Identity\Account;
use App\Look\Looks;
use App\Patients\Patient;
use Illuminate\Support\Carbon;

/** The exchange in the shape that screens need. */
final readonly class ExchangeReport
{
    public function __construct(private ExchangeRules $rules, private ExchangeDesk $desk, private Looks $looks, private LinkedFiles $files, private FhirShapes $shapes, private Measuring $measuring) {}

    /** @return array<string, mixed> */
    public function board(Centre $centre): array
    {
        $country = Country::of($centre->country);
        $from = Carbon::parse($country->today()->toDateString(), $country->timezone)->subDays($this->rules->number('days') - 1);
        $days = array_map(fn (int $i): string => $from->copy()->addDays($i)->toDateString(), range(0, $this->rules->number('days') - 1));
        // Counted by the database: a busy system asks some thousand times a day.
        $rows = ExchangeCall::query()->toBase()->where('created_at', '>=', $from->copy()->utc())->selectRaw('(created_at at time zone ?)::date::text as day, result, what, count(*) as many, sum(case when ms >= ? then 1 else 0 end) as slow', [$country->timezone, $this->rules->number('slowMs')])->groupBy('day', 'result', 'what')->get();
        $sum = fn (string $result): array => array_map(fn (string $d): int => (int) $rows->where('day', $d)->where('result', $result)->sum('many'), $days);
        $systems = ExchangeSystem::query()->orderByRaw("state = 'on' desc")->latest()->limit(50)->get();
        $yeses = ExchangeYes::query()->whereNull('ended_at')->where('until', '>=', $country->today()->toDateString())->toBase()->selectRaw('system_id, count(*) as many')->groupBy('system_id')->pluck('many', 'system_id');
        $last = ExchangeCall::query()->toBase()->where('result', 'read')->selectRaw('system_id, max(created_at) as at')->groupBy('system_id')->pluck('at', 'system_id');

        return [
            'systems' => array_values($systems->map(fn (ExchangeSystem $s): array => [...$this->system($s, $centre), 'people' => (int) ($yeses[$s->id] ?? 0), 'readAt' => isset($last[$s->id]) ? $this->at(Carbon::parse($last[$s->id], 'UTC'), $centre) : null])->all()),
            'numbers' => ['people' => (int) ExchangeYes::query()->whereNull('ended_at')->where('until', '>=', $country->today()->toDateString())->distinct()->count('patient_id'), 'read' => (int) $rows->where('result', 'read')->sum('many'), 'refused' => (int) $rows->where('result', 'refused')->sum('many'), 'slow' => (int) $rows->sum('slow')],
            'days' => ['labels' => array_map(fn (string $d): string => Carbon::parse($d)->format('j M'), $days), 'read' => $sum('read'), 'refused' => $sum('refused')],
            'kinds' => array_values($rows->where('result', 'read')->groupBy('what')->map(fn ($g, $what): array => ['what' => (string) $what, 'many' => (int) $g->sum('many')])->sortByDesc('many')->values()->all()),
            'why' => array_values(ExchangeCall::query()->toBase()->where('result', 'refused')->where('created_at', '>=', $from->copy()->utc())->selectRaw('why, count(*) as many')->groupBy('why')->orderByDesc('many')->get()->map(fn (object $r): array => ['why' => (string) $r->why, 'many' => (int) $r->many])->all()),
            'today' => $country->today()->toDateString(),
        ];
    }

    /** @return array<string, mixed> */
    public function one(ExchangeSystem $s, Centre $centre, bool $names): array
    {
        $yeses = ExchangeYes::query()->where('system_id', $s->id)->latest()->limit(200)->get();
        $patients = $names ? Patient::query()->whereKey($yeses->pluck('patient_id')->unique()->all())->get()->keyBy('id') : collect();
        $calls = ExchangeCall::query()->where('system_id', $s->id)->latest('id')->limit(40)->get();
        $who = $yeses->keyBy('id');

        return [
            ...$this->system($s, $centre), 'why' => $s->why, 'contact' => $s->contact, 'agreedOn' => $s->agreed_on, 'keyName' => $s->key_name, 'keyAt' => $this->at($s->key_at, $centre), 'madeBy' => (string) StaffMember::query()->find($s->made_by)?->name,
            'stopped' => $s->stopped_at === null ? null : ['at' => $this->at($s->stopped_at, $centre), 'why' => (string) $s->stopped_why], 'address' => $this->address($centre),
            'people' => array_values($yeses->map(fn (ExchangeYes $y): array => ['id' => $y->id, 'patientId' => $y->patient_id, 'name' => $patients->get($y->patient_id)?->name() ?? 'A patient', 'kinds' => $y->kinds, 'way' => $y->way, 'at' => $this->at($y->created_at, $centre), 'ended' => $y->ended_at === null ? null : ['at' => $this->at($y->ended_at, $centre), 'by' => (string) $y->ended_by]])->all()),
            'log' => array_values($calls->map(fn (ExchangeCall $c): array => ['id' => $c->id, 'what' => $c->what, 'result' => $c->result, 'why' => $c->why, 'many' => $c->many, 'ms' => $c->ms, 'at' => $this->at($c->created_at, $centre), 'who' => $c->yes_id === null ? null : ($patients->get($who->get($c->yes_id)?->patient_id)?->name() ?? null)])->all()),
        ];
    }

    /** @return array<string, mixed> At the desk: what one patient said about each system */
    public function patient(Patient $patient, Centre $centre): array
    {
        return ['patient' => ['id' => $patient->id, 'name' => $patient->name(), 'number' => $patient->file_number, 'unchecked' => $patient->unchecked, 'young' => $this->rules->tooYoung($patient->birth_date)], 'systems' => $this->systemsFor($patient, $centre)];
    }

    /** @return array{rows: list<array<string, mixed>>, young: list<string>} In the account of a patient, over all centres */
    public function mine(Account $account): array
    {
        $rows = [];
        $young = [];

        foreach (CareLink::query()->with('person')->whereIn('person_id', $account->people()->select('id'))->oldest()->get() as $link) {
            if ($this->rules->tooYoung($link->person->birth_date)) {
                $young[$link->person_id] = $link->person->first_name;

                continue;
            }

            // Another adult says it in the own account.
            if (! $link->seesAll() || ($link->person->relation !== 'self' && $link->person->isAdult())) {
                continue;
            }

            array_push($rows, ...($this->files->inside($link, function (Centre $centre) use ($link): array {
                $patient = $this->desk->on($centre) ? Patient::query()->where('unchecked', false)->find($link->patient_id) : null;

                return $patient === null ? [] : array_map(fn (array $s): array => [...$s, 'link' => $link->id, 'who' => $link->person->first_name, 'centre' => $this->looks->of($centre)->name()], $this->systemsFor($patient, $centre));
            }) ?? []));
        }

        return ['rows' => $rows, 'young' => array_values($young)];
    }

    /** @return array<string, mixed> For HQ: numbers of today, never a patient and never a system */
    public function forHq(): array
    {
        $states = ExchangeState::query()->get()->keyBy('for_centre_id');
        $rows = Centre::query()->whereKey($states->keys()->all())->where('status', 'active')->orderBy('name')->get()->map(function (Centre $c) use ($states): array {
            $s = $states->get($c->id) ?? new ExchangeState;
            $here = $s->day === Country::of($c->country)->today()->toDateString();

            return ['id' => $c->id, 'name' => $c->name, 'systems' => $s->systems, 'answered' => $here ? $s->answered : 0, 'refused' => $here ? $s->refused : 0, 'slow' => $here ? $s->slow : 0, 'workedAt' => $s->worked_at === null ? null : $this->at($s->worked_at, $c)];
        })->sortByDesc(fn (array $r): int => $r['refused'] + $r['slow'])->values();

        return ['rows' => array_values($rows->take(300)->all()), 'numbers' => ['centres' => $rows->where('systems', '>', 0)->count(), 'answered' => (int) $rows->sum('answered'), 'refused' => (int) $rows->sum('refused'), 'slow' => (int) $rows->sum('slow')]];
    }

    /** @return array<string, list<array<string, mixed>>> Invented people, in the same shapes as a real answer */
    public function example(Centre $centre): array
    {
        $day = Country::of($centre->country)->today();
        $at = $day->copy()->setTime(9, 20)->toIso8601String();
        $who = '0190a000-0000-7000-8000-000000000001';

        return [
            'Patient' => [$this->shapes->patient($who, ['first' => 'Example', 'last' => 'Patient', 'sex' => 'female', 'born' => '1980-05-01', 'file' => 1, 'centre' => $this->looks->of($centre)->name()])],
            'Observation' => $this->shapes->measured('0190a000-0000-7000-8000-000000000002', $who, ['systolic' => 124, 'diastolic' => 78, 'pulse' => 71, 'temperature' => 36.7], $this->measuring->measures, $this->measuring->awake, $at, 'Nurse Example'),
            'DiagnosticReport' => [$this->shapes->report('0190a000-0000-7000-8000-000000000003', $who, 'Example test', ['0190a000-0000-7000-8000-000000000004-0'], 'Invented for this example', false, $at)],
            'AllergyIntolerance' => [$this->shapes->allergy('0190a000-0000-7000-8000-000000000005', $who, 'Example allergy', $day->toDateString(), 'Dr Example')],
            'MedicationRequest' => [$this->shapes->medicine('0190a000-0000-7000-8000-000000000006-0', $who, ['name' => 'Example medicine', 'strength' => '10 mg', 'form' => 'tablet', 'quantity' => 30, 'unit' => 'tablets', 'how' => 'One in the morning', 'times' => 3], 'open', $day->toDateString(), 'Dr Example')],
            'Condition' => [$this->shapes->condition('0190a000-0000-7000-8000-000000000007', $who, 'Example: a cold', $day->toDateString(), 'Dr Example')],
        ];
    }

    public function address(Centre $centre): string
    {
        return url("/api/fhir/r4/{$centre->id}");
    }

    /** @return list<array<string, mixed>> */
    private function systemsFor(Patient $patient, Centre $centre): array
    {
        $today = $this->desk->today($centre);
        $yeses = ExchangeYes::query()->where('patient_id', $patient->id)->latest()->orderByDesc('id')->get()->groupBy('system_id');
        $systems = ExchangeSystem::query()->where(fn ($q) => $q->where(fn ($w) => $w->where('state', 'on')->where('until', '>=', $today))->orWhereIn('id', $yeses->keys()->all()))->orderBy('name')->get();
        $calls = ExchangeCall::query()->whereIn('yes_id', $yeses->flatten()->pluck('id')->all())->where('result', 'read')
            // An answer without a line gave nothing away, for example about medicines without a tick.
            ->where('many', '>', 0)->latest('id')->limit(200)->get()->groupBy('system_id');

        return array_values($systems->map(function (ExchangeSystem $s) use ($yeses, $calls, $patient, $today, $centre): array {
            $yes = $yeses->get($s->id)?->first(fn (ExchangeYes $y): bool => $y->ended_at === null);
            $open = $yes !== null && $this->desk->closed($yes, $s, $patient, $today) === null;

            return [
                'id' => $s->id, 'name' => $s->name, 'company' => $s->company, 'why' => $s->why, 'offers' => $s->kinds, 'until' => $s->until, 'state' => $s->now($today),
                'yes' => ! $open ? null : ['kinds' => $yes->kinds, 'way' => $yes->way, 'at' => $this->at($yes->created_at, $centre)], 'before' => $yeses->has($s->id) && ! $open,
                'reads' => array_values(($calls->get($s->id) ?? collect())->take(20)->map(fn (ExchangeCall $c): array => ['id' => $c->id, 'what' => $c->what, 'many' => $c->many, 'at' => $this->at($c->created_at, $centre)])->all()),
            ];
        })->all());
    }

    /** @return array<string, mixed> */
    private function system(ExchangeSystem $s, Centre $centre): array
    {
        return ['id' => $s->id, 'name' => $s->name, 'company' => $s->company, 'kinds' => $s->kinds, 'until' => $s->until, 'days' => (int) Carbon::parse($this->desk->today($centre))->diffInDays(Carbon::parse($s->until), false), 'state' => $s->now($this->desk->today($centre))];
    }

    private function at(Carbon $at, Centre $centre): string
    {
        return $at->copy()->setTimezone(Country::of($centre->country)->timezone)->format('Y-m-d H:i');
    }
}
