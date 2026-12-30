<?php

declare(strict_types=1);

namespace App\AfterCare;

use App\Access\Ability;
use App\Access\RoleBook;
use App\Bills\Bill;
use App\Care\CareBook;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\FirstHour\Arrival;
use App\FirstHour\ArrivalLine;
use App\FirstHour\ArrivalTask;
use App\Look\Looks;
use App\Matching\LetGoDesk;
use App\OwnPart\OwnMoney;
use App\Patients\Patient;
use App\Prices\Service;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Money after an emergency in the shape that screens need. The desk never reads why somebody came, or a word of the care team. */
final readonly class AfterCarePages
{
    /** What the desk has to do. The rest waits for others. */
    private const array DESK = ['unknown', 'payer', 'give', 'bill', 'asked'];

    public function __construct(private AfterCareRules $rules, private AfterCareDesk $desk, private OwnMoney $money, private RoleBook $roles, private Looks $looks) {}

    /** For the menu of the desk: what it can do now, and days that have come. */
    public function waiting(): int
    {
        $today = Country::here()->today()->toDateString();

        return $this->all()->filter(fn (array $r): bool => in_array($r['state'], self::DESK, true) || ($r['care']?->watch_on !== null && $r['care']->watch_on <= $today))->count();
    }

    /** Here now without a file. The program cannot stop a bill for somebody whom it does not know. */
    public function unnamed(): int
    {
        return Arrival::query()->where('state', 'on')->whereNull('patient_id')->count();
    }

    /** For the care team: nobody has written yet what was done, or that it is over. */
    public function team(): int
    {
        return $this->all()->filter(fn (array $r): bool => $this->needsTeam($r))->count();
    }

    /** @return array<string, mixed> */
    public function board(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $today = $country->today()->toDateString();
        $from = Carbon::now($country->timezone)->startOfWeek()->subWeeks($this->rules->number('weeks') - 1);
        $all = $this->all($from->copy()->utc());
        $recent = now()->subDays($this->rules->number('listDays'));
        $finished = fn (array $r): bool => in_array($r['state'], ['billed', 'settled', 'off'], true);
        $rows = $all->map(fn (array $r): array => $this->row($r, $country, $today));
        $weeks = array_map(fn (int $i): Carbon => $from->copy()->addWeeks($i), range(0, $this->rules->number('weeks') - 1));
        $of = fn (array $states, Carbon $w): int => $all->filter(fn (array $r): bool => in_array($r['state'], $states, true) && $r['arrival']->ended_at?->gte($w) === true && $r['arrival']->ended_at->lt($w->copy()->addWeek()))->count();
        $days = $all->filter(fn (array $r): bool => $r['state'] === 'billed' && $r['bill'] !== null && $r['bill']->created_at->gte($recent))->map(fn (array $r): int => (int) $r['arrival']->ended_at?->diffInDays($r['bill']->created_at));
        $payers = $all->filter(fn (array $r): bool => $r['care']?->payer !== null && $r['arrival']->ended_at?->gte($recent) === true)->countBy(fn (array $r): string => (string) $r['care']->payer);

        return [
            'can' => ['care' => $me->may(Ability::RunFirstHour), 'bill' => $me->may(Ability::MakeBills)], 'here' => Arrival::query()->where('state', 'on')->count(), 'unnamed' => $this->unnamed(),
            // Days that have come stand on top, then who has waited longest.
            'open' => array_values($rows->filter(fn (array $r): bool => ! in_array($r['state'], ['billed', 'settled', 'off'], true) || ($r['watch']['now'] ?? false))->sortBy(fn (array $r): string => (($r['watch']['now'] ?? false) ? '0' : '1').$r['left'])->all()),
            'done' => array_values($all->filter(fn (array $r): bool => $finished($r) && $r['arrival']->ended_at?->gte($recent) === true)->map(fn (array $r): array => $this->row($r, $country, $today))->sortByDesc('left')->take(40)->all()),
            'weeks' => ['labels' => array_map(fn (Carbon $w): string => $w->format('j M'), $weeks), 'settled' => array_map(fn (Carbon $w): int => $of(['billed', 'settled'], $w), $weeks), 'off' => array_map(fn (Carbon $w): int => $of(['off'], $w), $weeks), 'open' => array_map(fn (Carbon $w): int => $of(['care', 'unknown', 'asked', 'team', 'payer', 'give', 'waits', 'bill'], $w), $weeks)],
            'days' => $days->isEmpty() ? null : (int) round((float) $days->median()), 'payers' => array_map(fn (string $k, array $p): array => ['name' => $p['title'], 'value' => (int) ($payers[$k] ?? 0)], array_keys($this->rules->payers), $this->rules->payers),
        ];
    }

    /** @return array<string, mixed> */
    public function one(string $id, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $a = $this->arrival($id);
        $c = AfterCare::query()->where('arrival_id', $a->id)->first();
        $bill = $this->desk->bill($c);
        $r = ['arrival' => $a, 'care' => $c, 'bill' => $bill, 'state' => AfterCare::state($a, $c, $bill, $this->rules)];
        $names = StaffMember::query()->get()->pluck('name', 'id');
        $patient = $a->patient_id === null ? null : Patient::query()->withoutGlobalScope('real')->find($a->patient_id);
        [$care, $bills] = [$me->may(Ability::RunFirstHour), $me->may(Ability::MakeBills)];
        $said = fn (?string $by, ?Carbon $at): ?array => $at === null ? null : ['by' => (string) $names->get($by), 'at' => $this->time($at, $country)];

        return [
            ...$this->row($r, $country, $country->today()->toDateString()), 'today' => $country->today()->toDateString(), 'can' => ['care' => $care, 'bill' => $bills, 'say' => $me->may(Ability::CorrectBills) && ($c?->off_asked_by !== $me->id || LetGoDesk::alone($me))],
            'patient' => $patient === null ? null : ['id' => $patient->id, 'file' => $patient->file_number, 'born' => $patient->birth_date, 'aid' => $patient->medical_aid['scheme'] ?? null, 'opens' => $me->may(Ability::SeePatients)],
            'died' => $a->ended_why === 'died', 'calm' => $said($c?->calm_by, $c?->calm_at), 'done' => $c?->done === null ? null : ['services' => (object) $c->done, 'names' => $this->names($c->done), 'emergency' => $c->emergency, ...(array) $said($c->done_by, $c->done_at)],
            'given' => $c?->given_on === null ? null : ['on' => $c->given_on, 'reference' => $c->reference ?? ''], 'watchWords' => $c?->watch_words,
            'off' => $c?->off_asked_at === null ? null : ['why' => $c->off_why, ...(array) $said($c->off_asked_by, $c->off_asked_at), 'mine' => $c->off_asked_by === $me->id, 'said' => $said($c->off_by, $c->off_at)],
            'bill' => ! AfterCare::counts($bill) || $bill === null ? null : ['id' => $bill->id, 'number' => $bill->number, 'open' => $bill->open(), 'due' => $this->money->due($bill), 'opens' => $me->may(Ability::SeeBills)], 'told' => $c?->told_at === null ? null : $this->time($c->told_at, $country),
            'services' => $care ? array_values(Service::query()->where('offered', true)->orderBy('name')->get()->map(fn (Service $s): array => ['id' => $s->id, 'name' => $s->name])->all()) : [],
            // Only for the care team, as a help to remember.
            'did' => $care ? array_values(ArrivalTask::query()->where('arrival_id', $a->id)->whereNotNull('done_at')->orderBy('place')->get()->map(fn (ArrivalTask $t): string => $t->words)->all()) : [],
            'lines' => $c === null ? [] : array_values(AfterCareLine::query()->where('after_care_id', $c->id)->orderByDesc('id')->get()->map(fn (AfterCareLine $l): array => ['id' => $l->id, 'kind' => $l->kind, 'words' => $l->body['words'] ?? '', 'by' => (string) $names->get($l->made_by), 'at' => $this->time($l->created_at, $country)])->all()),
        ];
    }

    /**
     * For a fund, an employer or a medical aid: the times, and what was done as it stands in the price list. No illness.
     *
     * @return array<string, mixed>
     */
    public function paper(string $id, Centre $centre): array
    {
        $country = Country::of($centre->country);
        $a = $this->arrival($id);
        $c = AfterCare::query()->where('arrival_id', $a->id)->first();
        $patient = $a->patient_id === null ? null : Patient::query()->withoutGlobalScope('real')->find($a->patient_id);
        $first = fn (array $kinds): ?string => ($at = ArrivalLine::query()->where('arrival_id', $a->id)->whereIn('kind', $kinds)->orderBy('id')->first()?->created_at) === null ? null : $this->time($at, $country);
        $by = $c?->done_by === null ? null : StaffMember::query()->find($c->done_by);

        return [
            'id' => $a->id, 'number' => $a->number, 'centre' => $this->looks->of($centre)->name(), 'printed' => $this->time(now(), $country), 'name' => $a->name(), 'patient' => $patient === null ? null : ['file' => $patient->file_number, 'born' => $patient->birth_date],
            'times' => array_values(array_filter([['what' => 'At our door', 'at' => $this->time($a->came_at, $country)], ['what' => 'First measured', 'at' => $first(['values'])], ['what' => 'Left the emergency department', 'at' => $a->ended_at === null ? null : $this->time($a->ended_at, $country)], ['what' => 'The care team wrote that the emergency is over', 'at' => $c?->calm_at === null ? null : $this->time($c->calm_at, $country)]], fn (array $t): bool => $t['at'] !== null)),
            'emergency' => $c?->emergency, 'by' => $by === null ? null : ['name' => $by->name, 'job' => implode(', ', array_map($this->roles->title(...), $by->roles)), 'at' => $this->time($c->done_at ?? now(), $country)], 'done' => $c?->done === null ? [] : $this->names($c->done),
        ];
    }

    /** @return array{id: string, number: int, done: object, payer: string} What the page for a new bill fills in. A person looks at it */
    public function forBill(string $id, string $patientId): array
    {
        $a = $this->arrival($id);
        in_array($a->patient_id, CareBook::filesOf($patientId), true) || abort(404);
        $c = AfterCare::query()->where('arrival_id', $a->id)->first();

        return ['id' => $a->id, 'number' => $a->number, 'done' => (object) ($c->done ?? []), 'payer' => $c?->payer === 'aid' ? 'medical_aid' : 'cash'];
    }

    private function arrival(string $id): Arrival
    {
        $a = Arrival::query()->findOrFail($id);
        abort_if($a->state === 'on' || $a->ended_why === 'wrong', 404);

        return $a;
    }

    /**
     * Everybody whose money is not finished, and who has left since then.
     *
     * @return Collection<int, array{arrival: Arrival, care: ?AfterCare, bill: ?Bill, state: string}>
     */
    private function all(?Carbon $since = null): Collection
    {
        // A bill that counts and nothing to watch: finished too. A cancelled bill brings it back.
        $finished = AfterCare::query()->where(fn ($q) => $q->whereNotNull('off_at')->orWhereNotNull('settled_at')->orWhere(fn ($r) => $r->whereNull('watch_on')->whereNotNull('bill_id')->whereNotIn('bill_id', Bill::query()->whereNotNull('corrects_id')->select('corrects_id'))))->select('arrival_id');
        $arrivals = Arrival::query()->where('state', '<>', 'on')->where(fn ($q) => $q->whereNull('ended_why')->orWhere('ended_why', '<>', 'wrong'))
            ->where(fn ($q) => $since === null ? $q->whereNotIn('id', $finished) : $q->where('ended_at', '>=', $since)->orWhereNotIn('id', $finished))->orderByDesc('ended_at')->limit(5000)->get()->toBase();
        $cares = AfterCare::query()->whereIn('arrival_id', $arrivals->pluck('id'))->get()->keyBy('arrival_id');
        $bills = Bill::query()->with(['payments', 'creditNote'])->whereIn('id', $cares->pluck('bill_id')->filter())->get()->keyBy('id');

        return $arrivals->map(function (Arrival $a) use ($cares, $bills): array {
            $c = $cares->get($a->id);
            $bill = $c?->bill_id === null ? null : $bills->get($c->bill_id);

            return ['arrival' => $a, 'care' => $c, 'bill' => $bill, 'state' => AfterCare::state($a, $c, $bill, $this->rules)];
        })->values();
    }

    /** @param  array{arrival: Arrival, care: ?AfterCare, bill: ?Bill, state: string}  $r */
    private function needsTeam(array $r): bool
    {
        return ! in_array($r['state'], ['billed', 'settled', 'off', 'asked'], true) && ($r['state'] === 'care' || $r['care']?->done === null);
    }

    /**
     * @param  array{arrival: Arrival, care: ?AfterCare, bill: ?Bill, state: string}  $r
     * @return array<string, mixed>
     */
    private function row(array $r, Country $country, string $today): array
    {
        [$a, $c] = [$r['arrival'], $r['care']];

        return [
            'id' => $a->id, 'number' => $a->number, 'name' => $a->name(), 'age' => $a->who['age'], 'known' => $a->patient_id !== null, 'came' => $this->time($a->came_at, $country), 'left' => $this->time($a->ended_at ?? now(), $country), 'days' => (int) $a->ended_at?->diffInDays(now()),
            'state' => $r['state'], 'team' => $this->needsTeam($r), 'payer' => $c?->payer, 'watch' => $c?->watch_on === null ? null : ['on' => $c->watch_on, 'now' => $c->watch_on <= $today],
        ];
    }

    /**
     * @param  array<string, int>  $done
     * @return list<array{name: string, many: int}>
     */
    private function names(array $done): array
    {
        $names = Service::query()->whereIn('id', array_keys($done))->pluck('name', 'id');

        return array_map(fn (string $id, int $n): array => ['name' => (string) $names->get($id), 'many' => $n], array_keys($done), array_values($done));
    }

    private function time(Carbon $at, Country $country): string
    {
        return $at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i');
    }
}
