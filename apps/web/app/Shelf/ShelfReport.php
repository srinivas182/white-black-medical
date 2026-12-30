<?php

declare(strict_types=1);

namespace App\Shelf;

use App\Access\Ability;
use App\Booking\VisitForm;
use App\Care\StoryLines;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Scripts\Prescription;
use App\Scripts\ScriptReport;
use App\Scripts\ScriptRules;
use App\Tenancy\CentreContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** The shelf in the shapes of the screens. Names of patients only for people who give care or medicine. */
final readonly class ShelfReport
{
    private const int DAYS = 30;

    public function __construct(private ShelfRules $rules, private StoryLines $lines, private CentreContext $context) {}

    /** The number next to the menu: what this person can do something about. */
    public function waiting(Centre $centre, StaffMember $me): int
    {
        return $this->bookWaits($me)->count() + ($me->may(Ability::Dispense) ? ShelfGive::query()->where('state', 'ready')->count() : 0) + ($me->may(Ability::KeepShelf) ? count($this->arrived($centre)) : 0) + ($this->seesPeople($me) ? $this->openPulls()->count() : 0);
    }

    /** @return array<string, mixed> */
    public function board(Centre $centre, StaffMember $me): array
    {
        $today = Country::of($centre->country)->today();
        $items = $this->items($centre);
        $soon = $today->copy()->addDays($this->rules->number('soonDays'))->toDateString();
        $stock = ShelfStock::query()->with(['item', 'place'])->where('count', '>', 0)->orderByRaw('ends_on asc nulls last')->orderBy('id')->limit($this->rules->number('mostRows') * 4)->get();
        $pulled = Pulls::look($stock->pluck('item'));
        $ends = $stock->filter(fn (ShelfStock $s): bool => $s->ends_on !== null && $s->ends_on <= $soon);
        $months = collect(range(0, 5))->map(fn (int $i): Carbon => $today->copy()->startOfMonth()->addMonths($i));
        $since = now()->subDays(self::DAYS);
        $out = ShelfMove::query()->where('created_at', '>=', $since)->whereIn('kind', ['given', 'used', 'ward', 'waste'])->selectRaw('kind, count(*) as n')->groupBy('kind')->pluck('n', 'kind');

        return [
            'items' => $items,
            'numbers' => ['ready' => ShelfGive::query()->where('state', 'ready')->count(), 'low' => count(array_filter($items, fn (array $i): bool => $i['low'] && ! $i['off'])), 'soon' => $ends->filter(fn (ShelfStock $s): bool => $s->ends_on >= $today->toDateString())->count(), 'waits' => $me->may(Ability::Dispense) ? $this->open()->count() : null],
            'ends' => array_values($ends->map(fn (ShelfStock $s): array => $this->row($s, $today, $pulled($s->item, $s->batch)))->all()),
            'months' => ['labels' => $months->map(fn (Carbon $m): string => $m->format('M'))->all(), 'values' => $months->map(fn (Carbon $m): int => $stock->filter(fn (ShelfStock $s): bool => $s->ends_on !== null && str_starts_with($s->ends_on, $m->format('Y-m')))->count())->all()],
            'out' => array_map(fn (string $k): array => ['name' => $this->rules->kind($k), 'value' => (int) $out->get($k, 0)], $out->has('ward') ? ['given', 'used', 'ward', 'waste'] : ['given', 'used', 'waste']),
            'arrived' => $me->may(Ability::KeepShelf) ? $this->arrived($centre) : [],
            'names' => array_values($this->bookWaits($me)->with(['item', 'stock', 'person', 'second'])->orderBy('id')->limit(50)->get()->map(fn (ShelfMove $m): array => $this->move($m, $centre, false))->all()),
            'gives' => $me->may(Ability::Dispense) ? $this->ready($centre, $me) : [],
            'pulls' => $this->pulls($centre),
            'aside' => array_values($stock->filter(fn (ShelfStock $s): bool => $pulled($s->item, $s->batch))->map(fn (ShelfStock $s): array => $this->row($s, $today, true))->all()),
            'can' => $this->can($me),
        ];
    }

    /** @return array<string, mixed> */
    public function item(ShelfItem $item, Centre $centre, StaffMember $me): array
    {
        $today = Country::of($centre->country)->today();

        return [
            ...collect($this->items($centre, $item->id))->firstOrFail(), 'productId' => $item->product_id, 'code' => $item->code, 'places' => $this->places(), 'can' => $this->can($me),
            'stock' => array_values(ShelfStock::query()->with(['item', 'place'])->where('item_id', $item->id)->where('count', '>', 0)->orderByRaw('ends_on asc nulls last')->orderBy('id')->get()->map(fn (ShelfStock $s): array => $this->row($s, $today, Pulls::isPulled($item, $s->batch)))->all()),
            'moves' => array_values(ShelfMove::query()->with(['item', 'stock.place', 'person', 'patient', 'second.person'])->where('item_id', $item->id)->orderByDesc('id')->limit(50)->get()->map(fn (ShelfMove $m): array => $this->move($m, $centre, $this->seesPeople($me)))->all()),
            // Per week, to see how long it lasts.
            'weeks' => $this->weeks($item, $today),
        ];
    }

    /** @return array<string, mixed> What the form for new goods has to know */
    public function form(Centre $centre): array
    {
        return ['items' => $this->items($centre), 'places' => $this->places(), 'arrived' => $this->arrived($centre), 'units' => $this->rules->units()];
    }

    /** @return array<string, mixed> The rows of one place, without the numbers: who counts must not see them */
    public function toCount(?string $place): array
    {
        $places = $this->places();
        $at = in_array($place, $places, true) ? $place : ($places[0] ?? null);

        return ['places' => $places, 'place' => $at, 'rows' => $at === null ? [] : array_values(ShelfStock::query()->with('item')->where('count', '>', 0)->whereHas('place', fn (Builder $q) => $q->where('name', $at))->get()->sortBy(fn (ShelfStock $s): string => mb_strtolower($s->item->title()).$s->ends_on)->map(fn (ShelfStock $s): array => ['id' => $s->id, 'name' => $s->item->title(), 'unit' => $s->item->unit, 'batch' => $s->batch, 'ends' => $s->ends_on, 'book' => $s->item->book])->all())];
    }

    /** @return list<array{id: string, name: string, batch: string, ends: ?string, left: int, unit: string}> For the form of a treatment */
    public function toUse(Centre $centre, StaffMember $me): array
    {
        $today = Country::of($centre->country)->today()->toDateString();

        $stock = ShelfStock::query()->with('item')->whereNotIn('place_id', ShelfPlace::wards())->where('count', '>', 0)->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $today))->limit($this->rules->number('mostRows'))->get();
        $pulled = Pulls::look($stock->pluck('item'));

        return array_values($stock->filter(fn (ShelfStock $s): bool => (! $s->item->book || $me->may(Ability::Dispense)) && ! $pulled($s->item, $s->batch))->sortBy(fn (ShelfStock $s): string => mb_strtolower($s->item->title()).($s->ends_on ?? '9'))
            ->map(fn (ShelfStock $s): array => ['id' => $s->id, 'name' => $s->item->title(), 'batch' => $s->batch, 'ends' => $s->ends_on, 'left' => $s->count, 'unit' => $s->item->unit])->all());
    }

    /** @return array<string, mixed> */
    public function dispensary(Centre $centre, StaffMember $me): array
    {
        $today = Country::of($centre->country)->today()->toDateString();

        return [
            'scripts' => array_values($this->open()->with(['patient', 'person', 'given'])->orderByDesc('number')->limit(100)->get()->filter(fn (Prescription $p): bool => in_array($p->state($today), ['open', 'part'], true))
                ->map(fn (Prescription $p): array => ['id' => $p->id, 'number' => $p->number, 'day' => $p->day, 'patient' => $p->patient->name(), 'what' => implode(', ', array_column($p->read()['items'], 'name')), 'by' => $p->person->name, 'state' => $p->state($today)])->all()),
            'gives' => $this->ready($centre, $me), 'licence' => Dispensary::licence($me, $centre) !== null,
            'today' => ShelfGive::query()->where('state', 'done')->where('checked_at', '>=', Country::of($centre->country)->today())->count(),
            'low' => count(array_filter($this->items($centre), fn (array $i): bool => $i['schedule'] !== null && $i['low'] && ! $i['off'])),
        ];
    }

    /** @return array<string, mixed> One prescription, with what fits on the shelf */
    public function script(Prescription $script, Centre $centre, StaffMember $me): array
    {
        $doc = $script->read();
        $country = Country::of($centre->country);
        $items = ShelfItem::query()->where('off', false)->whereNotNull('schedule')->orderBy('name')->get();
        $told = $script->visit_id === null ? null : VisitForm::query()->where('visit_id', $script->visit_id)->first()?->health;

        return [
            'id' => $script->id, 'number' => $script->number, 'day' => $script->day, 'state' => $script->state($country->today()->toDateString()), 'signed' => $script->signed, 'allergies' => $doc['allergies'], 'told' => $told['allergies'] ?? null,
            'patient' => ['id' => $script->patient_id, 'name' => $doc['patient']['name'], 'age' => $doc['patient']['age'], 'born' => $doc['patient']['birthDate']], 'by' => $doc['prescriber']['name'], 'licence' => Dispensary::licence($me, $centre) !== null,
            'items' => array_map(function (array $i, int $n) use ($script, $items, $country): array {
                $fits = $items->filter(fn (ShelfItem $x): bool => Dispensary::plain($x->strength) === Dispensary::plain($i['strength']) && $x->unit === $i['unit'] && $x->schedule === $i['schedule'])
                    ->map(fn (ShelfItem $x): array => ['id' => $x->id, 'name' => $x->title(), 'same' => Dispensary::plain($x->name) === Dispensary::plain($i['name']), 'left' => (int) app(ShelfBook::class)->good($x, $country)->sum('count')])->sortByDesc('same');

                return ['line' => $n, 'name' => trim("{$i['name']} {$i['strength']}"), 'how' => $i['how'], 'unit' => $i['unit'], 'schedule' => $i['schedule'], 'most' => min($i['quantity'], ScriptReport::left($i, $script->given->where('item', $n))), 'fits' => array_values($fits->all())];
            }, $doc['items'], array_keys($doc['items'])),
            'gives' => array_values(ShelfGive::query()->with(['item', 'maker', 'checker', 'script'])->where('prescription_id', $script->id)->where('state', '!=', 'stopped')->latest()->orderByDesc('id')->get()->map(fn (ShelfGive $g): array => $this->give($g, $centre, $me))->all()),
        ];
    }

    /** @return array<string, mixed> The book for controlled medicines, one item and one month */
    public function book(?string $itemId, ?string $month, Centre $centre): array
    {
        $country = Country::of($centre->country);
        $items = ShelfItem::query()->where('book', true)->orderBy('name')->get();
        $item = $items->firstWhere('id', $itemId) ?? $items->first();
        $from = Carbon::parse(($month ?? $country->today()->format('Y-m')).'-01', $country->timezone);
        $to = $from->copy()->addMonth();
        $moves = fn (): Builder => ShelfMove::query()->where('item_id', $item?->id)->whereNotIn('kind', ShelfMove::INSIDE);
        $quarters = collect(range(0, 3))->map(fn (int $i): Carbon => $country->today()->startOfQuarter()->subQuarters($i));

        return [
            'items' => array_values($items->map(fn (ShelfItem $i): array => ['id' => $i->id, 'name' => $i->title()])->all()), 'month' => $from->format('Y-m'), 'months' => array_map(fn (int $i): string => $country->today()->startOfMonth()->subMonths($i)->format('Y-m'), range(0, 11)),
            'item' => $item === null ? null : ['id' => $item->id, 'name' => $item->title(), 'unit' => $item->unit, 'schedule' => $item->schedule, 'now' => (int) ShelfStock::query()->where('item_id', $item->id)->sum('count')],
            'before' => (int) ($moves()->where('created_at', '<', $from)->orderByDesc('id')->first()->balance ?? 0),
            'lines' => $item === null ? [] : array_values($moves()->with(['item', 'stock.place', 'person', 'patient', 'second.person'])->where('created_at', '>=', $from)->where('created_at', '<', $to)->orderBy('id')->limit(1000)->get()->map(fn (ShelfMove $m): array => [...$this->move($m, $centre, true), ...$this->bookWords($m)])->all()),
            // The law wants the balance of the last day of March, June, September and December.
            'quarters' => $item === null ? [] : array_values($quarters->map(fn (Carbon $q): array => ['day' => $q->copy()->subDay()->toDateString(), 'balance' => (int) ($moves()->where('created_at', '<', $q)->orderByDesc('id')->first()->balance ?? 0)])->all()),
        ];
    }

    /** @return array<string, mixed> */
    public function pull(ShelfPull $pull, Centre $centre, StaffMember $me): array
    {
        $people = $pull->people()->with(['patient', 'caller'])->get();

        return [
            ...$this->pullLine($pull, $centre), 'why' => $pull->why, 'by' => $pull->starter?->name, 'unit' => $pull->item->unit, 'itemId' => $pull->item_id,
            'aside' => (int) ShelfStock::query()->where('item_id', $pull->item_id)->when($pull->batch !== null, fn ($q) => $q->where('batch_plain', $pull->batch_plain))->sum('count'),
            // Minutes from the start until the messages went out.
            'minutes' => $pull->told_at === null ? null : (int) ceil($pull->created_at->diffInMinutes($pull->told_at)),
            'numbers' => ['found' => $people->count(), 'told' => $people->where('state', 'sent')->count(), 'reached' => $people->whereNotNull('reached_at')->count(), 'left' => $people->whereNull('reached_at')->count()],
            'people' => ! $this->seesPeople($me) ? null : array_values($people->sortBy(fn (ShelfPullPerson $p): string => ($p->reached_at === null ? '0' : '1').($p->state === 'call' ? '0' : '1').mb_strtolower($p->patient->last_name))->map(fn (ShelfPullPerson $p): array => ['id' => $p->id, 'patient' => $p->patient_id, 'name' => $p->patient->name(), 'phone' => $p->patient->phone, 'amount' => $p->amount, 'day' => $p->day, 'sure' => $p->sure, 'state' => $p->state, 'told' => $p->told_at === null ? null : $this->lines->here($p->told_at, $centre), 'reached' => $p->reached_at === null ? null : ['at' => $this->lines->here($p->reached_at, $centre), 'by' => $p->caller->name ?? '', 'note' => $p->note ?? '']])->all()),
        ];
    }

    /** @return array{keep: bool, give: bool, people: bool} */
    private function can(StaffMember $me): array
    {
        return ['keep' => $me->may(Ability::KeepShelf), 'give' => $me->may(Ability::Dispense), 'people' => $this->seesPeople($me)];
    }

    public function seesPeople(StaffMember $me): bool
    {
        return $me->may(Ability::Dispense) || $me->may(Ability::GiveCare);
    }

    /** @return list<array<string, mixed>> */
    private function items(Centre $centre, ?string $only = null): array
    {
        $today = Country::of($centre->country)->today()->toDateString();
        $stock = ShelfStock::query()->with('item')->whereNotIn('place_id', ShelfPlace::wards())->where('count', '>', 0)->when($only, fn ($q) => $q->where('item_id', $only))->get()->toBase();
        $pulled = Pulls::look($stock->pluck('item'));
        $stock = $stock->groupBy('item_id');
        $places = ShelfStock::query()->with('place')->whereNotIn('place_id', ShelfPlace::wards())->when($only, fn ($q) => $q->where('item_id', $only))->orderBy('updated_at')->orderBy('id')->get()->mapWithKeys(fn (ShelfStock $s): array => [$s->item_id => $s->place->name]);

        return array_values(ShelfItem::query()->when($only, fn ($q) => $q->whereKey($only))->orderByRaw('lower(name)')->orderBy('strength')->limit($this->rules->number('mostRows') * 4)->get()->map(function (ShelfItem $i) use ($stock, $pulled, $places, $today): array {
            $good = $stock->get($i->id, collect())->filter(fn (ShelfStock $s): bool => ($s->ends_on === null || $s->ends_on >= $today) && ! $pulled($i, $s->batch));
            $left = (int) $good->sum('count');

            return ['id' => $i->id, 'name' => $i->name, 'strength' => $i->strength, 'title' => $i->title(), 'unit' => $i->unit, 'schedule' => $i->schedule, 'book' => $i->book, 'least' => $i->least, 'side' => $i->side, 'off' => $i->off, 'left' => $left, 'low' => $left < $i->least, 'ends' => $good->min('ends_on'), 'place' => $places->get($i->id), 'store' => $i->product_id];
        })->all());
    }

    /** @return list<string> */
    private function places(): array
    {
        return array_values(array_map(strval(...), ShelfPlace::query()->whereNull('ward_id')->where('way', false)->orderByRaw('lower(name)')->pluck('name')->all()));
    }

    /** @return array<string, mixed> */
    private function row(ShelfStock $s, Carbon $today, bool $pulled): array
    {
        return ['id' => $s->id, 'itemId' => $s->item_id, 'name' => $s->item->title(), 'unit' => $s->item->unit, 'place' => $s->place->name, 'batch' => $s->batch, 'ends' => $s->ends_on, 'days' => $s->ends_on === null ? null : (int) Carbon::parse($today->toDateString())->diffInDays(Carbon::parse($s->ends_on), false), 'count' => $s->count, 'pulled' => $pulled];
    }

    /** @return array<string, mixed> */
    private function move(ShelfMove $m, Centre $centre, bool $people): array
    {
        return ['id' => $m->id, 'at' => $this->lines->here($m->created_at, $centre), 'kind' => $m->kind, 'name' => $m->item->title(), 'unit' => $m->item->unit, 'amount' => $m->amount, 'balance' => $m->balance, 'words' => $m->words, 'batch' => $m->stock->batch, 'by' => $m->person->name, 'book' => $m->item->book, 'second' => $m->second?->person->name, 'patient' => $people ? $m->patient?->name() : null];
    }

    /** @return array{inWords: string, address: ?string, prescriber: ?string} */
    private function bookWords(ShelfMove $m): array
    {
        $doc = $m->prescription_id === null ? null : Prescription::query()->find($m->prescription_id)?->read();

        return ['inWords' => ScriptRules::inWords(abs($m->amount)), 'address' => $doc['patient']['address'] ?? null, 'prescriber' => $doc === null ? null : "{$doc['prescriber']['name']}, {$doc['prescriber']['address']}"];
    }

    /**
     * Lines of the book that this person can put the second name to.
     *
     * @return Builder<ShelfMove>
     */
    private function bookWaits(StaffMember $me): Builder
    {
        return ShelfMove::query()->whereHas('item', fn (Builder $q) => $q->where('book', true))->whereNotIn('kind', ShelfMove::INSIDE)->whereNotIn('stock_id', ShelfStock::query()->whereIn('place_id', ShelfPlace::wards())->select('id'))->whereDoesntHave('second')->where('staff_member_id', '!=', $me->id)->when(! $me->may(Ability::Dispense), fn (Builder $q) => $q->whereRaw('false'));
    }

    /** @return Builder<Prescription> Medicine can still be given for these */
    private function open(): Builder
    {
        $today = Country::of(config()->string('platform.country'))->today()->toDateString();

        return Prescription::query()->whereNull('stopped_at')->where('ends_on', '>=', $today)->where(fn (Builder $q) => $q->where('present_until', '>=', $today)->orWhereHas('given'));
    }

    /** @return list<array<string, mixed>> */
    private function ready(Centre $centre, StaffMember $me): array
    {
        return array_values(ShelfGive::query()->with(['item', 'maker', 'checker', 'script'])->where('state', 'ready')->oldest()->orderBy('id')->limit(50)->get()->map(fn (ShelfGive $g): array => $this->give($g, $centre, $me))->all());
    }

    /** @return array<string, mixed> */
    public function give(ShelfGive $g, Centre $centre, StaffMember $me): array
    {
        $doc = $g->script->read();
        $line = $doc['items'][$g->line];
        $batches = ShelfStock::query()->with('place')->whereKey(array_column($g->picks, 'stock'))->get()->keyBy('id');
        $mine = $g->prepared_by === $me->id;

        return [
            'id' => $g->id, 'scriptId' => $g->prescription_id, 'number' => $g->script->number, 'state' => $g->state, 'item' => $g->item->title(), 'wrote' => trim("{$line['name']} {$line['strength']}"), 'amount' => $g->amount, 'unit' => $g->item->unit, 'how' => $line['how'], 'schedule' => $g->item->schedule, 'book' => $g->item->book,
            'patient' => $doc['patient']['name'], 'born' => $doc['patient']['birthDate'], 'allergies' => $doc['allergies'], 'by' => $g->maker->name, 'mine' => $mine, 'alone' => $g->item->book && $mine && Dispensary::others($me) === 0, 'mustWait' => $g->item->book && $mine && Dispensary::others($me) > 0,
            'batches' => array_map(fn (array $p): array => ['batch' => $batches[$p['stock']]->batch, 'ends' => $batches[$p['stock']]->ends_on, 'place' => $batches[$p['stock']]->place->name, 'amount' => $p['amount']], $g->picks),
            'at' => $this->lines->here($g->created_at, $centre), 'checked' => $g->checked_at === null ? null : ['by' => $g->checker->name ?? '', 'at' => $this->lines->here($g->checked_at, $centre)],
        ];
    }

    /** @return list<array<string, mixed>> Goods from the store that arrived and lie nowhere yet */
    private function arrived(Centre $centre): array
    {
        return array_values(DB::table('order_lines')->join('orders', 'orders.id', '=', 'order_lines.order_id')->join('vendors', 'vendors.id', '=', 'orders.vendor_id')->where('orders.for_centre_id', $this->context->requireCentreId())->where('orders.stage', 'received')->where('orders.received_at', '>=', now()->subDays($this->rules->number('orderDays')))
            ->whereNotIn('order_lines.id', ShelfMove::query()->whereNotNull('order_line_id')->select('order_line_id'))->whereNotIn('order_lines.id', DB::table('shelf_skips')->select('order_line_id'))
            ->orderBy('orders.received_at')->orderBy('order_lines.id')->limit(50)->get(['order_lines.id', 'order_lines.product_id', 'order_lines.name', 'order_lines.amount', 'order_lines.batch', 'orders.number', 'vendors.name as vendor'])
            ->map(fn (object $l): array => ['id' => (string) $l->id, 'product' => (string) $l->product_id, 'name' => (string) $l->name, 'amount' => (int) $l->amount, 'batch' => $l->batch === null ? '' : (string) $l->batch, 'order' => (int) $l->number, 'vendor' => (string) $l->vendor])->all());
    }

    /** @return Builder<ShelfPull> Somebody has not been reached yet */
    private function openPulls(): Builder
    {
        return ShelfPull::query()->whereHas('people', fn (Builder $q) => $q->whereNull('reached_at'));
    }

    /** @return list<array<string, mixed>> */
    private function pulls(Centre $centre): array
    {
        return array_values(ShelfPull::query()->with('item')->orderByDesc('number')->limit(20)->get()->map(fn (ShelfPull $p): array => $this->pullLine($p, $centre))->all());
    }

    /** @return array<string, mixed> */
    private function pullLine(ShelfPull $p, Centre $centre): array
    {
        return ['id' => $p->id, 'number' => $p->number, 'item' => $p->item->title(), 'batch' => $p->batch, 'at' => $this->lines->here($p->created_at, $centre), 'vendor' => $p->notice_id !== null, 'people' => $p->people()->count(), 'reached' => $p->people()->whereNotNull('reached_at')->count(), 'told' => $p->told_at !== null];
    }

    /** @return array{labels: list<string>, values: list<int>} */
    private function weeks(ShelfItem $item, Carbon $today): array
    {
        $monday = $today->copy()->startOfWeek();
        [$labels, $values] = [[], []];

        for ($i = 7; $i >= 0; $i--) {
            $from = $monday->copy()->subWeeks($i);
            $labels[] = $from->format('j M');
            $values[] = (int) abs((int) ShelfMove::query()->where('item_id', $item->id)->whereIn('kind', ['given', 'used', 'ward', 'back'])->where('created_at', '>=', $from)->where('created_at', '<', $from->copy()->addWeek())->sum('amount'));
        }

        return ['labels' => $labels, 'values' => $values];
    }
}
