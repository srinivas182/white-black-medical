<?php

declare(strict_types=1);

namespace App\WardStock;

use App\Access\Ability;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Patients\Patient;
use App\Shelf\Pulls;
use App\Shelf\ShelfBook;
use App\Shelf\ShelfItem;
use App\Shelf\ShelfMove;
use App\Shelf\ShelfPlace;
use App\Shelf\ShelfRules;
use App\Shelf\ShelfStock;
use App\Specialists\SpecialistBook;
use App\TheatreStock\TheatreUse;
use App\Wards\CaseDesk;
use App\Wards\NewsReport;
use App\Wards\PriceDesk;
use App\Wards\ShiftPages;
use App\Wards\Stay;
use App\Wards\StayItem;
use App\Wards\StayList;
use App\Wards\StayListPrice;
use App\Wards\Ward;
use App\Wards\WardGate;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Cupboards of the wards, what was used for one patient, and what of it has a price. */
final readonly class CupboardPages
{
    /** Days in the chart. */
    private const int DAYS = 14;

    public function __construct(private CupboardDesk $desk, private ChargeDesk $charges, private CaseDesk $cases, private ShelfBook $shelf, private ShelfRules $rules, private WardGate $gate, private ShiftPages $shift, private SpecialistBook $people) {}

    /** For the menu: what somebody has to receive, or to look at as the second person. */
    public function waiting(Centre $centre, StaffMember $me): int
    {
        if (! $me->may(Ability::SeeCupboards) || ! $this->desk->on($centre)) {
            return 0;
        }

        $places = $this->places($centre, $me);
        $trips = $this->trips($places, $me);

        return $trips['receive']->count() + $trips['missing']->count() + $this->seconds($places, $me)->count();
    }

    /** @return array<string, mixed> */
    public function board(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $names = $this->names();
        $places = $this->places($centre, $me);
        $rows = $this->contents($places, $country);
        $trips = $this->trips($places, $me);
        $seconds = $this->seconds($places, $me);
        $counts = StockCount::query()->whereIn('place_id', $places->pluck('id'))->orderBy('created_at')->get()->toBase()->keyBy('place_id');
        $wards = Ward::query()->where('active', true)->orderBy('name')->get();
        $open = StockTrip::query()->whereIn('to_id', $places->pluck('id'))->whereNull('received_at')->get(['id', 'to_id'])->countBy('to_id');
        $said = $this->said($trips['receive']->concat($trips['missing'])->concat($trips['away']), $names, $country);

        return [
            'at' => $this->time(now(), $country), 'me' => $me->id, 'wards' => array_values($wards->map(fn (Ward $w): array => ['id' => $w->id, 'name' => $w->name])->all()),
            'cupboards' => array_values($places->map(function (ShelfPlace $p) use ($rows, $counts, $wards, $open, $names, $country): array {
                $mine = $rows[$p->id];
                $last = $counts->get($p->id);

                return ['id' => $p->id, 'name' => $p->name, 'ward' => (string) $wards->firstWhere('id', $p->ward_id)?->name, 'locked' => $p->locked, 'things' => count($mine['items']), 'low' => array_values(array_filter($mine['items'], fn (array $i): bool => $i['low'])),
                    'soon' => count(array_filter($mine['stock'], fn (array $s): bool => $s['state'] === 'soon')), 'bad' => count(array_filter($mine['stock'], fn (array $s): bool => in_array($s['state'], ['ended', 'pulled'], true))), 'coming' => (int) ($open[$p->id] ?? 0),
                    'counted' => $last === null ? null : ['at' => $this->time($last->created_at, $country), 'by' => (string) $names->get($last->made_by), 'differences' => $last->differences]];
            })->all()),
            'receive' => $said($trips['receive']), 'missing' => $said($trips['missing']), 'away' => $said($trips['away']), 'seconds' => array_values($seconds->map(fn (ShelfMove $m): array => $this->line($m, $names, $country))->all()),
            'chart' => $this->past($places, $country), 'can' => $this->can($centre, $me), 'charges' => $this->can($centre, $me)['prices'] ? $this->charges->waiting() : 0,
        ];
    }

    /** @return array<string, mixed> One cupboard */
    public function cupboard(string $id, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $names = $this->names();
        $places = $this->places($centre, $me);
        $place = $places->firstWhere('id', $id) ?? abort(404);
        $rows = $this->contents($places->where('id', $id), $country)[$id];
        $trips = $this->trips($places->where('id', $id), $me);
        $can = $this->can($centre, $me);
        $said = $this->said($trips['receive']->concat($trips['away']), $names, $country);
        // Who counts must not see the number of the book. It comes with the answer when it does not fit.
        $moves = ShelfMove::query()->with(['item', 'stock.place', 'second'])->whereIn('stock_id', ShelfStock::query()->where('place_id', $id)->select('id'))->orderByDesc('id')->limit($place->locked ? 200 : 60)->get();

        return [
            'id' => $id, 'name' => $place->name, 'ward' => (string) Ward::query()->whereKey($place->ward_id)->value('name'), 'locked' => $place->locked, 'at' => $this->time(now(), $country), 'today' => $country->today()->toDateString(), 'items' => $rows['items'], 'stock' => $rows['stock'],
            'patients' => $can['use'] ? $this->patients($centre, $me, (string) $place->ward_id) : [], 'receive' => $said($trips['receive']), 'away' => $said($trips['away']), 'seconds' => array_values($this->seconds($places->where('id', $id), $me)->map(fn (ShelfMove $m): array => $this->line($m, $names, $country))->all()),
            'lines' => $this->balances($moves, $rows['items'], $names, $country),
            'counts' => array_values(StockCount::query()->where('place_id', $id)->orderByDesc('created_at')->limit(5)->get()->map(fn (StockCount $c): array => ['at' => $this->time($c->created_at, $country), 'by' => (string) $names->get($c->made_by), 'lines' => $c->lines, 'differences' => $c->differences])->all()),
            'shelf' => $can['fill'] ? $this->toSend($place, $country) : [], 'things' => $can['setup'] ? array_values(ShelfItem::query()->where('off', false)->orderByRaw('lower(name)')->orderBy('id')->get()->filter(fn (ShelfItem $i): bool => $place->locked || ! $i->book)->map(fn (ShelfItem $i): array => ['id' => $i->id, 'name' => $i->title(), 'unit' => $i->unit])->all()) : [], 'can' => $can,
        ];
    }

    /** @return array<string, mixed> What was used for one patient, day by day */
    public function stay(string $id, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $names = $this->names();
        $stay = Stay::query()->with(['patient' => fn ($q) => $q->withoutGlobalScope('real')])->findOrFail($id);
        $this->people->read('items', $stay->patient, $me);
        $can = $this->can($centre, $me);
        $uses = StockUse::query()->where('stay_id', $id)->orderByDesc('created_at')->orderByDesc('id')->get();
        $items = ShelfItem::query()->whereIn('id', $uses->pluck('item_id')->unique())->get()->keyBy('id');
        $batches = ShelfStock::query()->whereIn('id', $uses->pluck('stock_id')->unique())->get()->keyBy('id');
        $waits = CupboardDesk::waits()->whereIn('id', $uses->pluck('move_id'))->pluck('id')->all();
        $ward = NewsReport::ward($stay);

        return [
            'id' => $id, 'open' => $stay->state === 'in', 'patient' => $this->people->who($stay->patient), 'place' => $this->shift->here($centre, $me, true)['stays']->first(fn (array $s): bool => $s['stay']->id === $id)['place'] ?? null, 'today' => $country->today()->toDateString(), 'me' => $me->id,
            'uses' => array_values($uses->map(fn (StockUse $u): array => ['id' => $u->id, 'day' => $u->day, 'at' => $this->time($u->created_at, $country), 'item' => $u->item_id, 'name' => $items[$u->item_id]->title(), 'unit' => $items[$u->item_id]->unit, 'batch' => $batches[$u->stock_id]->batch, 'amount' => $u->amount, 'by' => (string) $names->get($u->made_by), 'waits' => in_array($u->move_id, $waits, true),
                'undone' => $u->undone_at === null ? null : ['by' => (string) $names->get((string) $u->undone_by), 'at' => $this->time($u->undone_at, $country), 'words' => (string) $u->undone_words]])->all()),
            'cupboards' => $can['use'] && $stay->state === 'in' ? $this->near($ward, $centre, $me) : [],
            'costs' => $can['costs'] ? $this->costs($stay, $uses->whereNull('undone_at')->values()->toBase(), $country) : null, 'can' => $can,
        ];
    }

    /** @return list<array<string, mixed>> What lies in the cupboards, the own ward first */
    public function near(?string $ward, Centre $centre, StaffMember $me): array
    {
        $here = $this->places($centre, $me)->sortBy(fn (ShelfPlace $p): string => ($p->ward_id === $ward ? '0' : '1').mb_strtolower($p->name))->values();
        $rows = $this->contents($here, Country::of($centre->country));

        return array_values($here->map(fn (ShelfPlace $p): array => ['id' => $p->id, 'name' => $p->name, 'locked' => $p->locked, 'stock' => $rows[$p->id]['stock']])->all());
    }

    /** @return array<string, mixed> For the office: what has no price yet, and what was used today and before */
    public function prices(Centre $centre): array
    {
        $country = Country::of($centre->country);
        $links = ChargeDesk::links();
        $uses = StockUse::query()->whereNull('undone_at')->get(['id', 'stay_id', 'item_id', 'amount', 'day'])->toBase();
        $used = $uses->groupBy('item_id');
        $names = $this->names();
        $places = ShelfPlace::query()->whereNotNull('ward_id')->pluck('id');
        $items = ShelfItem::query()->where(fn ($q) => $q->whereIn('id', $used->keys())->orWhereIn('id', ShelfStock::query()->whereIn('place_id', $places)->select('item_id'))->orWhereIn('id', TheatreUse::query()->whereNull('undone_at')->select('item_id')))->orderByRaw('lower(name)')->orderBy('id')->get();
        $prices = StayItem::query()->where(['active' => true, 'unit' => 'once'])->orderBy('name')->orderBy('id')->get();
        $stays = Stay::query()->with(['patient' => fn ($q) => $q->withoutGlobalScope('real')])->where('state', 'in')->whereIn('id', $uses->pluck('stay_id')->unique())->orderBy('in_at')->orderBy('id')->get();

        return [
            'today' => $country->today()->toDateString(), 'prices' => array_values($prices->map(fn (StayItem $i): array => ['id' => $i->id, 'name' => $i->name])->all()),
            'items' => array_values($items->map(function (ShelfItem $i) use ($links, $used, $prices, $names, $country): array {
                $link = $links->get($i->id);
                $of = $used->get($i->id) ?? new Collection;

                return ['id' => $i->id, 'name' => $i->title(), 'unit' => $i->unit, 'used' => (int) $of->sum('amount'), 'people' => $of->pluck('stay_id')->unique()->count(), 'state' => $link === null ? 'open' : ($link->stay_item_id === null ? 'free' : ($prices->contains('id', $link->stay_item_id) ? 'price' : 'gone')), 'price' => $link?->stay_item_id,
                    'by' => $link === null ? null : ['name' => (string) $names->get($link->made_by), 'at' => $this->time($link->created_at, $country)]];
            })->all()),
            'stays' => array_values($stays->map(function (Stay $s) use ($uses, $country): array {
                $costs = $this->costs($s, $uses->where('stay_id', $s->id)->values(), $country);

                return ['id' => $s->id, 'name' => $s->patient->name(), 'number' => $s->number, ...array_diff_key($costs, ['days' => 0]), 'today' => (int) (collect($costs['days'])->firstWhere('day', $country->today()->toDateString())['cents'] ?? 0)];
            })->all()),
        ];
    }

    /**
     * With the prices of the list that counts for this stay. A line without a price is said, never left out in silence.
     *
     * @param  Collection<int, StockUse>  $uses  Without what was taken back
     * @return array{list: ?string, cents: int, without: int, days: list<array{day: string, cents: int, without: int, lines: list<array{name: string, count: int, unit: string, cents: ?int, free: bool}>}>}
     */
    private function costs(Stay $s, Collection $uses, Country $country): array
    {
        $aid = $s->patient->payer === 'medical_aid' ? $s->patient->medical_aid : null;
        $list = $s->in_at === null ? null : PriceDesk::fits($this->cases->lists($s->in_at, $country), $aid);
        $prices = $list instanceof StayList ? StayListPrice::query()->where('list_id', $list->id)->pluck('cents', 'item_id') : new Collection;
        $links = ChargeDesk::links();
        $items = ShelfItem::query()->whereIn('id', $uses->pluck('item_id')->unique())->get()->keyBy('id');
        $days = $uses->groupBy('day')->sortKeysDesc()->map(function (Collection $of, string $day) use ($links, $prices, $items): array {
            $lines = array_values($of->groupBy('item_id')->map(function (Collection $same, string $item) use ($links, $prices, $items): array {
                $link = $links->get($item);
                $free = $link !== null && $link->stay_item_id === null;
                $each = $link?->stay_item_id === null ? null : $prices->get($link->stay_item_id);
                $count = (int) $same->sum('amount');

                return ['name' => $items[$item]->title(), 'count' => $count, 'unit' => $items[$item]->unit, 'cents' => $free ? 0 : ($each === null ? null : $count * (int) $each), 'free' => $free];
            })->sortBy(fn (array $l): string => ($l['cents'] === null ? '0' : '1').mb_strtolower($l['name']))->all());

            return ['day' => $day, 'cents' => (int) array_sum(array_column($lines, 'cents')), 'without' => count(array_filter($lines, fn (array $l): bool => $l['cents'] === null)), 'lines' => $lines];
        });

        return ['list' => $list === null ? null : PriceDesk::name($list), 'cents' => (int) $days->sum('cents'), 'without' => (int) $days->sum('without'), 'days' => array_values($days->all())];
    }

    /** @return Collection<int, ShelfPlace> Open ones, of the wards that this person may see */
    private function places(Centre $centre, StaffMember $me): Collection
    {
        $all = ShelfPlace::query()->whereNotNull('ward_id')->where('off', false)->orderByRaw('lower(name)')->orderBy('id')->get();

        // Whoever fills them up works for all wards.
        return $all->filter(fn (ShelfPlace $p): bool => $me->may(Ability::FillCupboards) || $this->gate->shows($centre, $me, $p->ward_id))->values();
    }

    /**
     * What lies in each cupboard, thing by thing and batch by batch.
     *
     * @param  Collection<int, ShelfPlace>  $places
     * @return array<string, array{items: list<array<string, mixed>>, stock: list<array<string, mixed>>}>
     */
    private function contents(Collection $places, Country $country): array
    {
        $ids = $places->pluck('id')->all();
        $today = $country->today();
        $soon = $today->copy()->addDays($this->rules->number('soonDays'))->toDateString();
        $stock = ShelfStock::query()->with('item')->whereIn('place_id', $ids)->where('count', '>', 0)->orderByRaw('ends_on asc nulls last')->orderBy('id')->get()->toBase();
        $pulled = Pulls::look($stock->pluck('item'));
        $levels = StockLevel::query()->whereIn('place_id', $ids)->orderBy('created_at')->orderBy('id')->get()->toBase()->keyBy(fn (StockLevel $l): string => "{$l->place_id}/{$l->item_id}");
        $items = ShelfItem::query()->whereIn('id', $levels->pluck('item_id')->merge($stock->pluck('item_id'))->unique())->get()->keyBy('id');
        $coming = StockTrip::query()->whereIn('to_id', $ids)->whereNull('received_at')->get(['id', 'to_id', 'item_id', 'amount'])->toBase();
        $out = [];

        foreach ($ids as $id) {
            $rows = $stock->where('place_id', $id)->map(fn (ShelfStock $s): array => ['id' => $s->id, 'item' => $s->item_id, 'name' => $s->item->title(), 'unit' => $s->item->unit, 'book' => $s->item->book, 'medicine' => $s->item->schedule !== null, 'batch' => $s->batch, 'ends' => $s->ends_on, 'count' => $s->count, 'state' => match (true) {
                $pulled($s->item, $s->batch) => 'pulled', $s->ends_on !== null && $s->ends_on < $today->toDateString() => 'ended', $s->ends_on !== null && $s->ends_on <= $soon => 'soon', default => 'good'
            }])->sortBy(fn (array $s): string => mb_strtolower($s['name']).($s['ends'] ?? '9'))->values();
            $here = $items->filter(fn (ShelfItem $i): bool => $levels->has("{$id}/{$i->id}") || $rows->contains('item', $i->id));
            $out[$id] = ['stock' => array_values($rows->all()), 'items' => array_values($here->map(function (ShelfItem $i) use ($id, $rows, $levels, $coming): array {
                $level = $levels->get("{$id}/{$i->id}");
                $left = (int) $rows->where('item', $i->id)->whereIn('state', ['good', 'soon'])->sum('count');

                return ['id' => $i->id, 'name' => $i->title(), 'unit' => $i->unit, 'left' => $left, 'least' => $level?->least, 'full' => $level?->full, 'low' => $level !== null && $left < $level->least, 'coming' => (int) $coming->where('to_id', $id)->where('item_id', $i->id)->sum('amount')];
            })->sortBy(fn (array $i): string => ($i['low'] ? '0' : '1').mb_strtolower($i['name']))->values()->all())];
        }

        return $out;
    }

    /** @return list<array{id: string, name: string, unit: string, there: int, ask: int}> What the shelf has, and how many would fill the cupboard up */
    private function toSend(ShelfPlace $place, Country $country): array
    {
        $here = collect($this->contents(new Collection([$place]), $country)[$place->id]['items'])->keyBy('id');

        return array_values(ShelfItem::query()->where('off', false)->orderByRaw('lower(name)')->orderBy('id')->get()->filter(fn (ShelfItem $i): bool => $place->locked || ! $i->book)->map(function (ShelfItem $i) use ($here, $country): array {
            $now = $here->get($i->id);

            return ['id' => $i->id, 'name' => $i->title(), 'unit' => $i->unit, 'there' => (int) $this->shelf->good($i, $country)->sum('count'), 'ask' => $now === null || $now['full'] === null ? 0 : max(0, $now['full'] - $now['left'] - $now['coming'])];
        })->all());
    }

    /**
     * @param  Collection<int, ShelfPlace>  $places
     * @return array{receive: Collection<int, StockTrip>, missing: Collection<int, StockTrip>, away: Collection<int, StockTrip>}
     */
    private function trips(Collection $places, StaffMember $me): array
    {
        $ids = $places->pluck('id')->all();
        $all = StockTrip::query()->where(fn ($q) => $q->whereIn('to_id', $ids)->orWhereIn('from_id', $ids))->where(fn ($q) => $q->whereNull('received_at')->orWhere(fn ($q) => $q->whereColumn('received', '<', 'amount')->whereNull('settled_at')))->orderBy('created_at')->orderBy('id')->get()->toBase();
        $open = $all->whereNull('received_at');
        $mine = fn (StockTrip $t): bool => $t->made_by !== $me->id && ($t->back ? $me->may(Ability::FillCupboards) : $me->may(Ability::UseCupboards) && in_array($t->to_id, $ids, true));

        return ['receive' => $open->filter($mine)->values(), 'missing' => $me->may(Ability::FillCupboards) ? $all->whereNotNull('received_at')->values() : new Collection, 'away' => $open->reject($mine)->values()];
    }

    /**
     * @param  Collection<int, StockTrip>  $all
     * @param  Collection<array-key, string>  $names
     * @return \Closure(Collection<int, StockTrip>): list<array<string, mixed>>
     */
    private function said(Collection $all, Collection $names, Country $country): \Closure
    {
        $items = ShelfItem::query()->whereIn('id', $all->pluck('item_id')->unique())->get()->keyBy('id');
        $places = ShelfPlace::query()->whereIn('id', $all->pluck('from_id')->merge($all->pluck('to_id'))->unique())->pluck('name', 'id');
        $stock = ShelfStock::query()->whereIn('id', $all->pluck('way_stock_id')->unique())->get()->keyBy('id');

        return fn (Collection $of): array => array_values($of->map(fn (StockTrip $t): array => ['id' => $t->id, 'name' => $items[$t->item_id]->title(), 'unit' => $items[$t->item_id]->unit, 'batch' => $stock[$t->way_stock_id]->batch, 'ends' => $stock[$t->way_stock_id]->ends_on, 'amount' => $t->amount, 'from' => (string) $places->get($t->from_id), 'to' => (string) $places->get($t->to_id), 'back' => $t->back, 'by' => (string) $names->get($t->made_by), 'at' => $this->time($t->created_at, $country), 'minutes' => (int) $t->created_at->diffInMinutes(now()),
            'received' => $t->received_at === null ? null : ['amount' => (int) $t->received, 'by' => (string) $names->get((string) $t->received_by), 'at' => $this->time($t->received_at, $country), 'words' => $t->received_words]])->all());
    }

    /**
     * @param  Collection<int, ShelfPlace>  $places
     * @return Collection<int, ShelfMove>
     */
    private function seconds(Collection $places, StaffMember $me): Collection
    {
        if (! $me->may(Ability::UseCupboards) && ! $me->may(Ability::FillCupboards)) {
            return new Collection;
        }

        $ids = $places->pluck('id')->all();

        return CupboardDesk::waits()->with(['item', 'stock.place', 'second'])->where('staff_member_id', '<>', $me->id)->orderBy('id')->limit(200)->get()->toBase()
            ->filter(fn (ShelfMove $m): bool => in_array($m->stock->place_id, $ids, true) || ($m->stock->place->way && $me->may(Ability::FillCupboards)))->values();
    }

    /**
     * @param  Collection<array-key, string>  $names
     * @return array<string, mixed>
     */
    private function line(ShelfMove $m, Collection $names, Country $country): array
    {
        return ['id' => $m->id, 'at' => $this->time($m->created_at, $country), 'kind' => $m->kind, 'item' => $m->item_id, 'name' => $m->item->title(), 'unit' => $m->item->unit, 'batch' => $m->stock->batch, 'where' => $m->stock->place->name, 'amount' => $m->amount, 'words' => $m->words, 'by' => (string) $names->get($m->staff_member_id), 'second' => $m->second === null ? null : (string) $names->get($m->second->staff_member_id), 'patient' => $m->patient_id === null ? null : $this->patientName($m->patient_id)];
    }

    /**
     * How many lay in this cupboard after each line. Counted back from now, so the newest one always fits.
     *
     * @param  \Illuminate\Database\Eloquent\Collection<int, ShelfMove>  $moves  The newest first
     * @param  list<array<string, mixed>>  $items
     * @param  Collection<array-key, string>  $names
     * @return list<array<string, mixed>>
     */
    private function balances(Collection $moves, array $items, Collection $names, Country $country): array
    {
        $now = ShelfStock::query()->whereIn('id', $moves->pluck('stock_id')->unique())->get(['id', 'item_id', 'place_id'])->pluck('place_id')->first();
        $left = $now === null ? [] : ShelfStock::query()->where('place_id', $now)->selectRaw('item_id, sum(count) as n')->groupBy('item_id')->pluck('n', 'item_id')->map(fn (mixed $n): int => (int) $n)->all();
        $needs = CupboardDesk::waits()->whereIn('id', $moves->modelKeys())->pluck('id')->all();

        return array_values($moves->toBase()->map(function (ShelfMove $m) use (&$left, $needs, $names, $country): array {
            $after = $left[$m->item_id] ?? 0;
            $left[$m->item_id] = $after - $m->amount;

            return [...$this->line($m, $names, $country), 'balance' => $after, 'waits' => in_array($m->id, $needs, true)];
        })->all());
    }

    /** @return list<array{id: string, name: string, place: ?string}> */
    private function patients(Centre $centre, StaffMember $me, string $ward): array
    {
        return array_values($this->shift->here($centre, $me)['stays']->filter(fn (array $s): bool => $s['wardId'] === $ward)->map(fn (array $s): array => ['id' => $s['stay']->id, 'name' => $s['stay']->patient->name(), 'place' => $s['place']])->all());
    }

    /**
     * @param  Collection<int, ShelfPlace>  $places
     * @return array{labels: list<string>, taken: list<int>, thrown: list<int>}
     */
    private function past(Collection $places, Country $country): array
    {
        $from = $country->today()->subDays(self::DAYS - 1);
        $moves = ShelfMove::query()->whereIn('stock_id', ShelfStock::query()->whereIn('place_id', $places->pluck('id'))->select('id'))->whereIn('kind', ['ward', 'waste'])->where('created_at', '>=', $from)->get(['id', 'kind', 'created_at'])->toBase()->groupBy(fn (ShelfMove $m): string => $m->created_at->copy()->setTimezone($country->timezone)->toDateString());
        $out = ['labels' => [], 'taken' => [], 'thrown' => []];

        for ($i = 0; $i < self::DAYS; $i++) {
            $day = $from->copy()->addDays($i);
            $of = $moves->get($day->toDateString()) ?? new Collection;
            $out['labels'][] = $day->format('j M');
            $out['taken'][] = $of->where('kind', 'ward')->count();
            $out['thrown'][] = $of->where('kind', 'waste')->count();
        }

        return $out;
    }

    /** @return array{use: bool, fill: bool, setup: bool, costs: bool, prices: bool} */
    private function can(Centre $centre, StaffMember $me): array
    {
        $money = $this->charges->on($centre);

        return ['use' => $me->may(Ability::UseCupboards), 'fill' => $me->may(Ability::FillCupboards), 'setup' => $me->may(Ability::SetUpCupboards), 'costs' => $money && $me->may(Ability::CountStays), 'prices' => $money && $me->may(Ability::WriteStayPrices)];
    }

    private function patientName(string $id): string
    {
        return Patient::query()->withoutGlobalScope('real')->findOrFail($id)->name();
    }

    /** @return Collection<array-key, string> */
    private function names(): Collection
    {
        return StaffMember::query()->orderBy('id')->get()->toBase()->pluck('name', 'id');
    }

    private function time(Carbon $at, Country $country): string
    {
        return $at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i');
    }
}
