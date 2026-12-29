<?php

declare(strict_types=1);

namespace App\Wards;

use App\Access\Ability;
use App\Bills\Bill;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Specialists\SpecialistBook;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Prices of a stay, estimates, and how close they were. */
final readonly class PriceReport
{
    private const int LEARN_MONTHS = 12;

    public function __construct(private PriceDesk $desk, private SpecialistBook $people) {}

    /** @return array<string, mixed> */
    public function board(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $today = $country->today();
        $now = $this->desk->onDay($today->toDateString());
        $items = StayItem::query()->orderByDesc('active')->orderBy('name')->orderBy('id')->get();
        $counts = StayListPrice::query()->toBase()->selectRaw('list_id, count(*) as many')->groupBy('list_id')->pluck('many', 'list_id');
        $wards = Ward::query()->pluck('name', 'id');
        $lists = StayList::query()->where('state', '<>', 'dropped')->orderByDesc('starts_on')->orderByDesc('created_at')->orderByDesc('id')->limit(200)->get();
        $rules = DepositRule::query()->orderBy('id')->get()->keyBy('who');

        return [
            'lists' => array_values($lists->map(fn (StayList $l): array => [
                'id' => $l->id, 'name' => PriceDesk::name($l), 'own' => $l->scheme === null, 'from' => $l->starts_on, 'many' => (int) ($counts[$l->id] ?? 0),
                'state' => $l->state !== 'agreed' ? $l->state : ($now->contains(fn (StayList $n): bool => $n->id === $l->id) ? 'now' : ($l->starts_on > $today->toDateString() ? 'later' : 'old')),
            ])->all()),
            'items' => array_values($items->where('active', true)->map(fn (StayItem $i): array => ['id' => $i->id, 'name' => $i->name, 'unit' => $i->unit, 'ward' => $i->ward_id === null ? null : $wards[$i->ward_id]])->all()),
            'wards' => array_values(Ward::query()->where('active', true)->orderBy('name')->get()->map(fn (Ward $w): array => ['id' => $w->id, 'name' => $w->name])->all()),
            'missing' => $this->missing($country), 'rules' => array_map(fn (string $who): array => ['who' => $who, 'way' => $rules->get($who)->way ?? 'none', 'percent' => $rules->get($who)?->percent, 'cents' => $rules->get($who)?->cents], ['own', 'aid']),
            'learned' => $this->learned($country), 'can' => $this->can($me), 'today' => $today->toDateString(),
        ];
    }

    /** @return array<string, mixed> One list, beside the one that it came from */
    public function list(string $id, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $l = StayList::query()->findOrFail($id);
        $names = StaffMember::query()->pluck('name', 'id');
        $prices = StayListPrice::query()->where('list_id', $l->id)->pluck('cents', 'item_id');
        $before = $l->from_id === null ? new Collection : StayListPrice::query()->where('list_id', $l->from_id)->pluck('cents', 'item_id');
        $items = StayItem::query()->where(fn ($q) => $q->where('active', $l->state === 'draft')->orWhereIn('id', $prices->keys()))->orderBy('name')->orderBy('id')->get();
        $can = $this->can($me);

        return [
            'id' => $l->id, 'name' => PriceDesk::name($l), 'state' => $l->state, 'from' => $l->starts_on, 'back' => $l->back_words, 'madeBy' => (string) ($names[$l->made_by] ?? ''), 'agreedBy' => $l->agreed_by === null ? null : (string) ($names[$l->agreed_by] ?? ''), 'agreedAt' => $l->agreed_at === null ? null : $this->time($l->agreed_at, $country),
            'rows' => array_values($items->map(fn (StayItem $i): array => ['id' => $i->id, 'name' => $i->name, 'unit' => $i->unit, 'cents' => isset($prices[$i->id]) ? (int) $prices[$i->id] : null, 'before' => isset($before[$i->id]) ? (int) $before[$i->id] : null])->all()),
            'can' => $can, 'mayAgree' => $can['agree'] && $l->state === 'waiting' && ! in_array($me->id, [$l->made_by, $l->sent_by], true), 'today' => $country->today()->toDateString(),
        ];
    }

    /** @return array<string, mixed> */
    public function estimate(string $id, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $p = StayPlan::query()->with(['patient' => fn ($q) => $q->withoutGlobalScope('real')])->findOrFail($id);
        $this->people->read('estimate', $p->patient, $me);
        $names = StaffMember::query()->pluck('name', 'id');
        $lists = $this->desk->onDay($p->day);
        $aid = $p->patient->payer === 'medical_aid' ? $p->patient->medical_aid : null;
        $fits = PriceDesk::fits($lists, $aid);
        $prices = StayListPrice::query()->whereIn('list_id', $lists->pluck('id'))->get()->groupBy('list_id');
        $items = StayItem::query()->where('active', true)->orderBy('name')->orderBy('id')->get();
        $last = StayEstimate::query()->where('plan_id', $p->id)->orderByDesc('created_at')->orderByDesc('id')->first();
        $admission = Admission::query()->where('plan_id', $p->id)->first();
        $said = $admission === null ? null : StayPermission::query()->where('admission_id', $admission->id)->orderByDesc('id')->first();
        $cost = StayCost::query()->where('plan_id', $p->id)->orderByDesc('id')->first();

        return [
            'id' => $p->id, 'patient' => $this->people->who($p->patient), 'state' => $p->state, 'day' => $p->day, 'nights' => $p->nights, 'ward' => $p->ward_id === null ? null : ['id' => $p->ward_id, 'name' => Ward::query()->whereKey($p->ward_id)->value('name')],
            'aid' => $aid === null ? null : ['scheme' => $aid['scheme'], 'plan' => $aid['plan'], 'said' => $said?->state, 'days' => $said?->days, 'words' => $me->may(Ability::AskPermissions) ? $said?->words : null],
            'fits' => $fits?->id,
            'lists' => array_values($lists->sortBy(fn (StayList $l): string => $l->scheme === null ? '' : mb_strtolower(PriceDesk::name($l)))->map(fn (StayList $l): array => ['id' => $l->id, 'name' => PriceDesk::name($l), 'from' => $l->starts_on, 'prices' => (object) ($prices->get($l->id)?->pluck('cents', 'item_id')->all() ?? [])])->all()),
            'items' => array_values($items->map(fn (StayItem $i): array => ['id' => $i->id, 'name' => $i->name, 'unit' => $i->unit, 'ward' => $i->ward_id])->all()),
            'last' => $last === null ? null : ['lines' => $last->lines, 'by' => (string) ($names[$last->made_by] ?? ''), 'at' => $this->time($last->created_at, $country)],
            'told' => $cost === null ? null : ['total' => $cost->total_cents, 'least' => $cost->least_cents, 'most' => $cost->most_cents, 'words' => $cost->words],
            'bills' => $p->state === 'here' ? $this->bills($p) : [], 'can' => $this->can($me),
        ];
    }

    /** @return list<array{id: string, number: int, day: string, total: int, on: bool}> Bills from the day of the stay on */
    private function bills(StayPlan $p): array
    {
        $on = StayBill::query()->where('plan_id', $p->id)->pluck('bill_id')->all();
        $others = StayBill::query()->where('plan_id', '<>', $p->id)->select('bill_id');

        return array_values(Bill::query()->with('creditNote')->where('patient_id', $p->patient_id)->whereNull('corrects_id')->where('day', '>=', $p->day)->whereNotIn('id', $others)->orderBy('number')->limit(60)->get()
            ->map(fn (Bill $b): array => ['id' => $b->id, 'number' => $b->number, 'day' => $b->day, 'total' => $this->billed($b), 'on' => in_array($b->id, $on, true)])->all());
    }

    private function billed(Bill $b): int
    {
        return $b->total_cents + ($b->creditNote->total_cents ?? 0);
    }

    /**
     * What was told against what was billed. The number that the patient saw last before the stay.
     *
     * @return array{rows: list<array{plan: string, name: string, day: string, told: int, billed: int}>, waits: int}
     */
    private function learned(Country $country): array
    {
        $since = $country->today()->copy()->subMonths(self::LEARN_MONTHS)->toDateString();
        $told = StayPlan::query()->where('state', 'here')->where('day', '>=', $since)->whereIn('id', StayCost::query()->select('plan_id'))->orderByDesc('day')->orderByDesc('id')->limit(500)->get();
        $costs = StayCost::query()->whereIn('plan_id', $told->modelKeys())->orderBy('id')->get()->keyBy('plan_id');
        $links = StayBill::query()->whereIn('plan_id', $told->modelKeys())->get()->groupBy('plan_id');
        $bills = Bill::query()->with('creditNote')->whereKey($links->flatten()->pluck('bill_id'))->get()->keyBy('id');
        $numbers = Stay::query()->whereKey($told->pluck('stay_id')->filter())->pluck('number', 'id');
        $rows = $told->filter(fn (StayPlan $p): bool => $links->has($p->id))->map(fn (StayPlan $p): array => [
            'plan' => $p->id, 'name' => 'Stay '.($numbers[$p->stay_id] ?? ''), 'day' => $p->day, 'told' => $costs[$p->id]->total_cents, 'billed' => (int) $links[$p->id]->sum(fn (StayBill $b): int => $this->billed($bills[$b->bill_id])),
        ]);

        return ['rows' => array_values($rows->all()), 'waits' => $told->count() - $rows->count()];
    }

    /** @return list<array{name: string, many: int}> Medical aids of people who come in the next 30 days, and for which no list counts */
    private function missing(Country $country): array
    {
        $today = $country->today();
        $plans = StayPlan::query()->with('patient')->where('state', 'planned')->whereBetween('day', [$today->toDateString(), $today->copy()->addDays(30)->toDateString()])->limit(500)->get();
        $byDay = [];
        $missing = [];

        foreach ($plans as $p) {
            $aid = $p->patient->payer === 'medical_aid' ? $p->patient->medical_aid : null;

            if (PriceDesk::fits($byDay[$p->day] ??= $this->desk->onDay($p->day), $aid) === null) {
                $name = $aid === null ? 'People who pay themselves' : str($aid['scheme'])->squish()->toString();
                $missing[mb_strtolower($name)] = ['name' => $name === '' ? 'No name of the medical aid in the file' : $name, 'many' => ($missing[mb_strtolower($name)]['many'] ?? 0) + 1];
            }
        }

        usort($missing, fn (array $a, array $b): int => [$b['many'], $a['name']] <=> [$a['many'], $b['name']]);

        return $missing;
    }

    /** @return array{write: bool, agree: bool, count: bool, beds: bool} */
    private function can(StaffMember $me): array
    {
        return ['write' => $me->may(Ability::WriteStayPrices), 'agree' => $me->may(Ability::AgreeStayPrices), 'count' => $me->may(Ability::CountStays), 'beds' => $me->may(Ability::SeeStays)];
    }

    private function time(Carbon $at, Country $country): string
    {
        return $at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i');
    }
}
