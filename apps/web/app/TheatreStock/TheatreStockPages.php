<?php

declare(strict_types=1);

namespace App\TheatreStock;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Safety\NoticeDesk;
use App\Shelf\Pulls;
use App\Shelf\ShelfItem;
use App\Shelf\ShelfStock;
use App\Specialists\SpecialistBook;
use App\Theatre\TheatreCase;
use App\Wards\CaseDesk;
use App\Wards\PriceDesk;
use App\Wards\Stay;
use App\Wards\StayItem;
use App\Wards\StayListPrice;
use App\Wards\WardGate;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** What an operation used, what stands open with vendors, and who carries which batch. */
final readonly class TheatreStockPages
{
    public function __construct(private TheatreStockRules $rules, private TheatreStockDesk $desk, private TheatreCharges $charges, private CaseDesk $cases, private PriceDesk $prices, private SpecialistBook $people, private WardGate $gate, private ActivityLog $log) {}

    /** @return array<string, mixed> */
    public function case(string $id, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $case = TheatreCase::query()->with(['patient', 'arrival'])->findOrFail($id);
        $file = $case->file();
        $stay = $file === null ? null : Stay::query()->whereIn('state', ['asked', 'in'])->where('patient_id', $file->id)->first();
        abort_unless($this->gate->shows($centre, $me, $stay?->ward_id), 404);
        $file === null || $this->people->read('theatre', $file, $me);
        $names = StaffMember::query()->pluck('name', 'id');
        $uses = TheatreUse::query()->where('case_id', $id)->orderByDesc('created_at')->orderByDesc('id')->get()->toBase();
        $times = TheatreStockDesk::times($id);
        $may = $me->may(Ability::UseTheatreThings) && $case->off_at === null;

        return [
            'id' => $id, 'name' => $case->name(), 'number' => $file?->file_number, 'what' => $case->what, 'side' => $case->side, 'day' => $case->day, 'signed' => $case->closed_at !== null, 'may' => $may,
            'carries' => $this->rows($this->desk->carried($case), $names, $country),
            'uses' => $this->rows($uses, $names, $country), 'shelf' => $may ? $this->shelf($centre, $case->side) : [], 'items' => $may ? array_values(ShelfItem::query()->where(['off' => false, 'book' => false])->orderByRaw('lower(name)')->orderBy('id')->get()->map(fn (ShelfItem $i): array => ['id' => $i->id, 'name' => $i->title()])->all()) : [],
            'times' => array_map(fn (string $m): array => ['key' => $m, 'at' => isset($times[$m]) ? $this->time($times[$m], $country) : null], array_keys($this->rules->moments)),
            'room' => isset($times['room'], $times['out']) ? (int) round($times['room']->diffInMinutes($times['out'])) : null, 'cut' => isset($times['cut'], $times['close']) ? (int) round($times['cut']->diffInMinutes($times['close'])) : null,
            'costs' => ($me->may(Ability::CountStays) || $me->may(Ability::SettleTheatreThings)) && $this->prices->on($centre) ? $this->costs($case, $country) : null,
        ];
    }

    /** @return array<string, mixed> */
    public function board(string $find, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $names = StaffMember::query()->pluck('name', 'id');
        $open = TheatreUse::query()->whereNotNull('brought')->whereNull('undone_at')->whereNull('settled_at')->orderBy('created_at')->orderBy('id')->limit($this->rules->number('mostRows'))->get()->toBase();
        $done = TheatreUse::query()->whereNotNull('settled_at')->whereNull('undone_at')->orderByDesc('settled_at')->limit(10)->get()->toBase();
        $months = array_map(fn (int $n): Carbon => $country->today()->startOfMonth()->subMonthsNoOverflow($n), array_reverse(range(0, $this->rules->number('months') - 1)));
        $all = TheatreUse::query()->whereNull('undone_at')->where('day', '>=', $months[0]->toDateString())->get(['id', 'centre_id', 'way', 'amount', 'day', 'scanned', 'stop'])->toBase();
        $of = fn (array $ways): array => array_map(fn (Carbon $m): int => (int) $all->whereIn('way', $ways)->filter(fn (TheatreUse $u): bool => str_starts_with($u->day, $m->format('Y-m')))->sum('amount'), $months);
        $rule = TheatreTimeRule::now();
        $money = $me->may(Ability::WriteStayPrices) && $this->prices->on($centre);

        return [
            'find' => $find, 'found' => $find === '' ? null : $this->find($find, $centre, $me), 'open' => $this->rows($open, $names, $country), 'done' => $this->rows($done, $names, $country), 'answers' => $this->answers($open->concat($done)),
            'numbers' => ['stays' => (int) $all->where('way', 'stays')->sum('amount'), 'opened' => (int) $all->where('way', 'opened')->sum('amount'), 'scanned' => $all->isEmpty() ? null : (int) round(100 * $all->where('scanned', true)->count() / $all->count()), 'stopped' => $all->whereNotNull('stop')->count()],
            'chart' => ['labels' => array_map(fn (Carbon $m): string => $m->format('M'), $months), 'used' => $of(['stays', 'used']), 'opened' => $of(['opened'])], 'can' => ['settle' => $me->may(Ability::SettleTheatreThings), 'prices' => $money],
            'rule' => $rule === null ? null : ['item' => $rule->stay_item_id, 'since' => $rule->since, 'till' => $rule->till, 'step' => $rule->step, 'least' => $rule->least, 'by' => (string) $names->get($rule->made_by), 'at' => $this->time($rule->created_at, $country)],
            'minutes' => $money ? array_values(StayItem::query()->where(['active' => true, 'unit' => 'minute'])->orderBy('name')->get()->map(fn (StayItem $i): array => ['id' => $i->id, 'name' => $i->name])->all()) : [],
        ];
    }

    /**
     * Who carries it? By batch, serial number, name or the number in the bars.
     *
     * @return array{people: int, rows: list<array<string, mixed>>, more: bool}
     */
    private function find(string $find, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $look = $this->desk->look($find, $centre);
        $plain = NoticeDesk::plain($look['batch'] !== '' ? $look['batch'] : $find);
        $like = '%'.addcslashes(mb_strtolower($find), '%_\\').'%';
        $most = $this->rules->number('mostRows');
        $uses = TheatreUse::query()->with(['case.patient', 'case.arrival'])->whereNull('undone_at')->where('way', 'stays')
            ->where(fn ($q) => $look['item'] !== null
                ? $q->where('item_id', $look['item'])->when($look['batch'] !== '', fn ($b) => $b->whereIn('stock_id', ShelfStock::query()->where('batch_plain', $plain)->select('id')))
                : $q->when($plain !== '', fn ($b) => $b->whereIn('stock_id', ShelfStock::query()->where('batch_plain', $plain)->select('id')))->orWhereRaw('lower(serial) = ?', [mb_strtolower($find)])->orWhereIn('item_id', ShelfItem::query()->whereRaw('lower(name) like ?', [$like])->select('id')))
            ->orderByDesc('created_at')->orderByDesc('id')->limit($most + 1)->get()->toBase();
        $names = StaffMember::query()->pluck('name', 'id');
        $rows = $this->rows($uses->take($most), $names, $country);
        $cases = $uses->keyBy('id');
        // Names of patients are on this list, so the log says who looked.
        $this->log->centre($me, 'theatre.found', ['what' => mb_substr($find, 0, 60), 'number' => (string) count($rows)]);

        return ['people' => $uses->take($most)->map(fn (TheatreUse $u): string => $u->case->file()->id ?? $u->case_id)->unique()->count(), 'more' => $uses->count() > $most,
            'rows' => array_map(function (array $r) use ($cases): array {
                $case = $cases->firstOrFail('id', $r['id'])->case;

                return [...$r, 'case' => $case->id, 'patient' => $case->name(), 'number' => $case->file()?->file_number, 'phone' => $case->file()?->phone];
            }, $rows)];
    }

    /**
     * @param  Collection<int, TheatreUse>  $uses
     * @param  Collection<array-key, mixed>  $names
     * @return list<array<string, mixed>>
     */
    private function rows(Collection $uses, Collection $names, Country $country): array
    {
        $items = ShelfItem::query()->whereIn('id', $uses->pluck('item_id')->unique())->get()->keyBy('id');
        $stock = ShelfStock::query()->whereIn('id', $uses->pluck('stock_id')->unique())->get()->keyBy('id');
        $pulled = Pulls::look($items->all());

        return array_values($uses->map(function (TheatreUse $u) use ($items, $stock, $names, $pulled, $country): array {
            [$item, $lies] = [$items->firstOrFail('id', $u->item_id), $stock->firstOrFail('id', $u->stock_id)];

            return ['id' => $u->id, 'case' => $u->case_id, 'way' => $u->way, 'name' => $item->title(), 'unit' => $item->unit, 'amount' => $u->amount, 'batch' => $lies->batch, 'ends' => $lies->ends_on, 'serial' => $u->serial, 'place' => $u->place, 'brought' => $u->brought, 'scanned' => $u->scanned, 'stop' => $u->stop, 'over' => $u->over,
                // Called back after it was used: that is what this list is for.
                'pulled' => $pulled($item, $lies->batch), 'day' => $u->day, 'at' => $this->time($u->created_at, $country), 'by' => (string) $names->get($u->made_by),
                'settled' => $u->settled_at === null ? null : ['by' => (string) $names->get((string) $u->settled_by), 'at' => $this->time($u->settled_at, $country), 'words' => (string) $u->settled_words], 'out' => $u->out_at === null ? null : ['by' => (string) $names->get((string) $u->out_by), 'at' => $this->time($u->out_at, $country), 'words' => (string) $u->out_words], 'undone' => $u->undone_at === null ? null : ['by' => (string) $names->get((string) $u->undone_by), 'at' => $this->time($u->undone_at, $country), 'words' => (string) $u->undone_words]];
        })->all());
    }

    /**
     * What the vendor has said to it.
     *
     * @param  Collection<int, TheatreUse>  $uses
     * @return object By use
     */
    private function answers(Collection $uses): object
    {
        return (object) UsedGoods::query()->whereIn('use_id', $uses->pluck('id'))->get()->mapWithKeys(fn (UsedGoods $g): array => [$g->use_id => ['seen' => $g->seen_at !== null, 'answer' => $g->answer]])->all();
    }

    /** @return list<array<string, mixed>> */
    private function shelf(Centre $centre, string $side): array
    {
        $all = $this->desk->shelf()->get()->toBase()->reject(fn (ShelfStock $s): bool => $s->item->book || $s->item->off);
        $pulled = Pulls::look($all->map(fn (ShelfStock $s): ShelfItem => $s->item)->all());
        $today = Country::of($centre->country)->today()->toDateString();

        return array_values($all->map(fn (ShelfStock $s): array => ['id' => $s->id, 'item' => $s->item_id, 'name' => $s->item->title(), 'unit' => $s->item->unit, 'place' => $s->place->name, 'batch' => $s->batch, 'ends' => $s->ends_on, 'left' => $s->count, 'state' => $pulled($s->item, $s->batch) ? 'pulled' : ($s->item->side !== null && in_array($side, ['left', 'right'], true) && $s->item->side !== $side ? 'side' : ($s->ends_on !== null && $s->ends_on < $today ? 'ended' : 'good'))])
            ->sortBy(fn (array $s): string => mb_strtolower($s['name']).($s['ends'] ?? '9999'))->all());
    }

    /** @return array{list: ?string, cents: int, without: int, stay: ?string, lines: list<array<string, mixed>>} */
    private function costs(TheatreCase $case, Country $country): array
    {
        $stay = $this->charges->stay($case);
        $file = $case->file();
        $list = $stay?->in_at === null || $file === null ? null : PriceDesk::fits($this->cases->lists($stay->in_at, $country), $file->payer === 'medical_aid' ? $file->medical_aid : null);
        $prices = $list === null ? new Collection : StayListPrice::query()->where('list_id', $list->id)->pluck('cents', 'item_id')->toBase();
        $lines = $this->charges->lines($case->id, $prices);

        return ['list' => $list === null ? null : PriceDesk::name($list), 'cents' => (int) array_sum(array_column($lines, 'cents')), 'without' => count(array_filter($lines, fn (array $l): bool => $l['cents'] === null)), 'stay' => $stay?->id, 'lines' => $lines];
    }

    private function time(Carbon $at, Country $country): string
    {
        return $at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i');
    }
}
