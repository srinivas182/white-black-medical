<?php

declare(strict_types=1);

namespace App\Wards;

use App\Access\Ability;
use App\Bills\BillSettings;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Look\Looks;
use App\Scripts\ScriptCode;
use App\Specialists\SpecialistBook;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Who is taken in, and what is still missing. */
final readonly class AdmissionReport
{
    /** So many days a stay that is over still stands here, when something of the person is still here. */
    private const int LEFT_DAYS = 90;

    public function __construct(private AdmissionDesk $desk, private DepositDesk $money, private SpecialistBook $people, private WardRules $rules, private Looks $looks, private WardGate $gate, private BandDesk $band) {}

    /** @return array<string, mixed> */
    public function board(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $today = $country->today();
        $real = ['patient' => fn ($q) => $q->withoutGlobalScope('real')];
        $stays = Stay::query()->with($real)->where(fn ($q) => $q->whereIn('state', ['asked', 'in'])->orWhere(fn ($q) => $q->where('ended_at', '>=', now()->subDays(self::LEFT_DAYS))->where(fn ($q) => $q
            ->whereIn('id', StayValuable::query()->whereNotIn('id', ValuableMove::query()->where('kind', 'back')->select('valuable_id'))->select('stay_id'))
            ->orWhereIn('id', Admission::query()->whereIn('id', StayMoney::query()->groupBy('admission_id')->havingRaw('sum(amount_cents) > 0')->select('admission_id'))->select('stay_id')))))
            ->orderBy('asked_at')->orderBy('id')->limit(400)->get();
        $plans = StayPlan::query()->with($real)->where('state', 'planned')->where('day', '<=', $today->copy()->addDays(7)->toDateString())->orderBy('day')->orderBy('time')->orderBy('id')->limit(200)->get();
        $of = Admission::query()->whereIn('stay_id', $stays->modelKeys())->orWhereIn('plan_id', $plans->modelKeys())->get();
        $facts = $this->facts($of, $stays, $country);
        $byStay = $of->keyBy('stay_id');
        $byPlan = $of->keyBy('plan_id');
        $wards = Ward::query()->pluck('name', 'id');
        $beds = BedTime::query()->whereNull('until_at')->pluck('bed_id', 'stay_id');
        $names = Bed::query()->whereKey($beds->values())->get()->keyBy('id');
        $bands = StayBand::query()->whereIn('stay_id', $stays->modelKeys())->whereNull('ended_at')->get()->keyBy('stay_id');
        // People of other wards are counted, and not named.
        $all = count($stays) + count($plans);
        $stays = $stays->filter(fn (Stay $s): bool => $this->gate->shows($centre, $me, ($bed = $names->get($beds[$s->id] ?? '')) === null ? $s->ward_id : $bed->ward_id))->values();
        $plans = $plans->filter(fn (StayPlan $p): bool => $this->gate->shows($centre, $me, $p->ward_id))->values();
        $none = ['permission' => null, 'asked' => 0, 'held' => 0, 'things' => 0];
        $rows = [
            ...$stays->map(fn (Stay $s): array => [
                'kind' => 'stay', 'id' => $s->id, 'name' => $s->patient->name(), 'number' => $s->patient->file_number, 'state' => $s->state === 'in' || $s->state === 'asked' ? 'here' : 'gone', 'day' => $this->time($s->in_at ?? $s->asked_at, $country),
                'place' => ($bed = $names->get($beds[$s->id] ?? '')) === null ? null : "{$wards[$bed->ward_id]}, bed {$bed->name}", 'band' => ($b = $bands->get($s->id)) === null ? 'none' : ($b->known ? 'yes' : 'unknown'), 'aid' => $s->patient->payer === 'medical_aid', ...($facts[$byStay->get($s->id)->id ?? ''] ?? $none),
            ])->all(),
            ...$plans->map(fn (StayPlan $p): array => [
                'kind' => 'plan', 'id' => $p->id, 'name' => $p->patient->name(), 'number' => $p->patient->file_number, 'state' => 'comes', 'day' => $p->day.($p->time === null ? '' : ' '.substr($p->time, 0, 5)),
                'place' => $p->ward_id === null ? null : $wards[$p->ward_id], 'band' => null, 'aid' => $p->patient->payer === 'medical_aid', ...($facts[$byPlan->get($p->id)->id ?? ''] ?? $none),
            ])->all(),
        ];

        return ['rows' => $rows, 'elsewhere' => $all - count($rows), 'today' => $today->toDateString(), 'chart' => $this->chart($country), 'can' => $this->can($me)];
    }

    /** @return array<string, mixed> */
    public function file(string $id, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $a = Admission::query()->findOrFail($id);
        $person = $this->desk->patient($a);
        $this->people->read('admission', $person, $me);
        $stay = $a->stay_id === null ? null : Stay::query()->findOrFail($a->stay_id);
        $plan = $a->plan_id === null ? null : StayPlan::query()->findOrFail($a->plan_id);
        $names = StaffMember::query()->pluck('name', 'id');
        $by = fn (?string $who): string => (string) ($names[$who] ?? '');
        $can = $this->can($me);
        $says = StayPermission::query()->where('admission_id', $a->id)->orderByDesc('id')->get();
        $asks = DepositAsk::query()->where('admission_id', $a->id)->orderByDesc('id')->get();
        $checks = StayCheck::query()->where('stay_id', $a->stay_id)->get()->keyBy('id');
        $bands = StayBand::query()->where('stay_id', $a->stay_id)->orderByDesc('created_at')->orderByDesc('id')->get();
        $held = DepositDesk::held($a->id);

        return [
            'id' => $a->id, 'patient' => $this->people->who($person), 'state' => $stay === null ? ($plan?->state === 'off' ? 'off' : 'comes') : (in_array($stay->state, ['asked', 'in'], true) ? 'here' : 'gone'), 'stay' => $stay?->id, 'number' => $stay?->number, 'plan' => $plan?->id, 'day' => $stay === null ? (string) $plan?->day : $this->time($stay->in_at ?? $stay->asked_at, $country),
            'aid' => $person->payer === 'medical_aid' ? ['name' => $person->medical_aid['scheme'] ?? '', 'number' => $can['permission'] ? ($person->medical_aid['member'] ?? '') : ''] : null,
            'stands' => AdmissionDesk::stands($says->first(), $stay, $country),
            'permissions' => array_values($says->map(fn (StayPermission $p): array => ['id' => $p->id, 'state' => $p->state, 'number' => $p->number, 'until' => $p->until_day, 'days' => $p->days, 'who' => $p->said_by, 'words' => $can['permission'] ? $p->words : null, 'by' => $by($p->made_by), 'at' => $this->time($p->created_at, $country)])->all()),
            'asks' => array_values($asks->map(fn (DepositAsk $x): array => ['id' => $x->id, 'cents' => $x->cents, 'words' => $x->words, 'by' => $by($x->made_by), 'at' => $this->time($x->created_at, $country)])->all()),
            // By the own rule of the hospital. Null: none.
            'proposal' => $can['deposit'] && app(PriceDesk::class)->on($centre) ? EstimateDesk::deposit($person->payer === 'medical_aid', $plan === null ? null : StayCost::query()->where('plan_id', $plan->id)->orderByDesc('id')->first()) : null,
            'money' => $this->moneyLines($a, $names, $country), 'held' => (object) $held, 'bills' => $can['bills'] && $held !== [] ? $this->money->bills($person->id) : [],
            'bands' => array_values($bands->map(function (StayBand $b) use ($checks, $by, $country): array {
                $c = $checks[$b->check_id];

                return ['id' => $b->id, 'code' => $b->code, 'known' => $b->known, 'fits' => array_values(array_filter([$c->name_said ? 'Name' : null, $c->born_said ? 'Birth date' : null, $c->document === null ? null : ($this->rules->documents[$c->document] ?? $c->document)])), 'told' => $c->told_by, 'words' => $c->words, 'by' => $by($b->made_by), 'at' => $this->time($b->created_at, $country), 'ended' => $b->ended_at === null ? null : $this->time($b->ended_at, $country), 'why' => $b->end_words];
            })->all()),
            'things' => $this->things($a->stay_id, $names, $country),
            'team' => $can['admit'] ? array_values(StaffMember::query()->where('status', 'active')->whereKeyNot($me->id)->get()->toBase()->sortBy(fn (StaffMember $m): string => mb_strtolower($m->name))->map(fn (StaffMember $m): array => ['id' => $m->id, 'name' => $m->name])->all()) : [],
            'can' => $can, 'today' => $country->today()->toDateString(),
        ];
    }

    /** @return array<string, mixed> For the sheet with the band */
    public function band(string $id, Centre $centre): array
    {
        $a = Admission::query()->findOrFail($id);
        $b = StayBand::query()->where('stay_id', $a->stay_id)->whereNull('ended_at')->firstOrFail();
        $person = $this->desk->patient($a);

        return ['id' => $a->id, 'centre' => $this->looks->of($centre)->name(), 'known' => $b->known, 'name' => $person->name(), 'born' => $person->birth_date, 'file' => $person->file_number, 'code' => $b->code, 'picture' => ScriptCode::draw($b->code), 'size' => $this->band->size()];
    }

    /** @return array<string, mixed> What the patient takes along: money that came, and things that are kept */
    public function paper(string $id, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $a = Admission::query()->findOrFail($id);
        $person = $this->desk->patient($a);
        $this->people->read('admission', $person, $me);
        $names = StaffMember::query()->pluck('name', 'id');

        return ['id' => $a->id, 'look' => $this->looks->of($centre)->front(), 'centre' => $centre->name, 'address' => BillSettings::current()->address, 'patient' => ['name' => $person->name(), 'number' => $person->file_number], 'made' => $this->time(now(), $country), 'by' => $me->name, 'money' => $this->moneyLines($a, $names, $country), 'things' => $this->things($a->stay_id, $names, $country)];
    }

    /** @return array{band: string, things: int, held: int} For the page of a stay */
    public function short(string $stay): array
    {
        $a = Admission::query()->where('stay_id', $stay)->first();
        $band = StayBand::query()->where('stay_id', $stay)->whereNull('ended_at')->first();

        return ['band' => $band === null ? 'none' : ($band->known ? 'yes' : 'unknown'), 'things' => StayValuable::query()->where('stay_id', $stay)->whereNotIn('id', ValuableMove::query()->where('kind', 'back')->select('valuable_id'))->count(), 'held' => $a === null ? 0 : array_sum(DepositDesk::held($a->id))];
    }

    /**
     * @param  list<string>  $plans
     * @return array<string, array{deposit: ?array{asked: int, paid: int, words: ?string}, aid: ?string}> What the patient sees, by planned day
     */
    public function forPatient(array $plans, Centre $centre): array
    {
        if (! $this->desk->on($centre)) {
            return [];
        }

        $of = Admission::query()->whereIn('plan_id', $plans)->get();
        $asks = DepositAsk::query()->whereIn('admission_id', $of->modelKeys())->orderBy('id')->get()->keyBy('admission_id');
        $facts = $this->facts($of, new Collection, Country::of($centre->country));

        return $of->mapWithKeys(fn (Admission $a): array => [(string) $a->plan_id => [
            'deposit' => ($facts[$a->id]['asked'] > 0 || $facts[$a->id]['held'] > 0) ? ['asked' => $facts[$a->id]['asked'], 'paid' => $facts[$a->id]['held'], 'words' => $asks->get($a->id)?->words] : null, 'aid' => $facts[$a->id]['permission']['state'] ?? null,
        ]])->all();
    }

    /**
     * @param  Collection<array-key, Admission>  $of
     * @param  Collection<array-key, Stay>  $stays
     * @return array<string, array{permission: ?array{state: string, late: bool}, asked: int, held: int, things: int}>
     */
    private function facts(Collection $of, Collection $stays, Country $country): array
    {
        $ids = $of->pluck('id')->all();
        $says = StayPermission::query()->whereIn('admission_id', $ids)->orderBy('id')->get()->keyBy('admission_id');
        $asks = DepositAsk::query()->whereIn('admission_id', $ids)->orderBy('id')->get()->keyBy('admission_id');
        $held = StayMoney::query()->whereIn('admission_id', $ids)->get()->groupBy('admission_id');
        $things = StayValuable::query()->whereIn('stay_id', $of->pluck('stay_id')->filter())->whereNotIn('id', ValuableMove::query()->where('kind', 'back')->select('valuable_id'))->get()->countBy('stay_id');
        $byId = $stays->keyBy('id');
        $facts = [];

        foreach ($of as $a) {
            $facts[$a->id] = ['permission' => AdmissionDesk::stands($says->get($a->id), $byId->get($a->stay_id ?? ''), $country), 'asked' => $asks->get($a->id)->cents ?? 0, 'held' => (int) $held->get($a->id)?->sum('amount_cents'), 'things' => (int) ($things[$a->stay_id ?? ''] ?? 0)];
        }

        return $facts;
    }

    /** @return array{labels: list<string>, with: list<int>, without: list<int>} People who came in, the last 14 days, with and without a band */
    private function chart(Country $country): array
    {
        $days = array_map(fn (int $n): Carbon => $country->today()->subDays($n), range(13, 0));
        $stays = Stay::query()->whereNotNull('in_at')->where('in_at', '>=', $days[0])->get(['id', 'in_at']);
        $has = StayBand::query()->whereIn('stay_id', $stays->modelKeys())->distinct()->pluck('stay_id')->flip();
        $count = fn (Carbon $d, bool $with): int => $stays->filter(fn (Stay $s): bool => $s->in_at?->copy()->setTimezone($country->timezone)->isSameDay($d) === true && $has->has($s->id) === $with)->count();

        return ['labels' => array_map(fn (Carbon $d): string => $d->format('j M'), $days), 'with' => array_map(fn (Carbon $d): int => $count($d, true), $days), 'without' => array_map(fn (Carbon $d): int => $count($d, false), $days)];
    }

    /**
     * @param  Collection<array-key, mixed>  $names
     * @return list<array<string, mixed>>
     */
    private function moneyLines(Admission $a, Collection $names, Country $country): array
    {
        return array_values(StayMoney::query()->where('admission_id', $a->id)->orderByDesc('number')->get()->map(fn (StayMoney $m): array => ['id' => $m->id, 'number' => $m->number, 'way' => $m->way->label(), 'cents' => $m->amount_cents, 'bill' => $m->payment_id !== null, 'note' => $m->note, 'by' => (string) ($names[$m->made_by] ?? ''), 'at' => $this->time($m->created_at, $country)])->all());
    }

    /**
     * @param  Collection<array-key, mixed>  $names
     * @return list<array<string, mixed>>
     */
    private function things(?string $stay, Collection $names, Country $country): array
    {
        $things = StayValuable::query()->where('stay_id', $stay)->orderBy('created_at')->orderBy('id')->get();
        $moves = ValuableMove::query()->whereIn('valuable_id', $things->modelKeys())->orderBy('id')->get()->groupBy('valuable_id');

        return array_values($things->map(function (StayValuable $v) use ($moves, $names, $country): array {
            $of = $moves->get($v->id) ?? new Collection;
            $back = $of->firstWhere('kind', 'back');

            return ['id' => $v->id, 'what' => $v->what, 'kept' => $of->where('kind', 'moved')->last()->words ?? $v->kept, 'by' => (string) ($names[$v->taken_by] ?? ''), 'witness' => $v->witness, 'at' => $this->time($v->created_at, $country), 'back' => $back === null ? null : ['to' => $back->words, 'by' => (string) ($names[$back->made_by] ?? ''), 'witness' => $back->witness, 'at' => $this->time($back->created_at, $country)]];
        })->all());
    }

    /** @return array{admit: bool, permission: bool, deposit: bool, cash: bool, bills: bool, setup: bool, plan: bool} */
    private function can(StaffMember $me): array
    {
        return ['admit' => $me->may(Ability::AdmitPeople), 'permission' => $me->may(Ability::AskPermissions), 'deposit' => $me->may(Ability::TakeDeposits), 'cash' => $me->may(Ability::MakeBills), 'bills' => $me->may(Ability::MakeBills), 'setup' => $me->may(Ability::SetUpWards), 'plan' => $me->may(Ability::PlanStays)];
    }

    private function time(Carbon $at, Country $country): string
    {
        return $at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i');
    }
}
