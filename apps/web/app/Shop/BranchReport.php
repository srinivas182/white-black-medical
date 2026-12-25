<?php

declare(strict_types=1);

namespace App\Shop;

use App\Buying\Order;
use App\Buying\OrderRules;
use App\Country\Country;
use App\Safety\NoticeDesk;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Branches and their shelves, for head office and for the branch itself. */
final readonly class BranchReport
{
    private const int WEEKS = 8;

    /** A shelf is called soon when it ends in so many days. */
    private const int SOON = 60;

    public function __construct(private OrderRules $rules) {}

    /** @return array<string, mixed> */
    public function overview(Vendor $v): array
    {
        $today = Country::of($v->country)->today()->toDateString();
        $branches = $v->branches()->get();
        $stock = BranchStock::query()->with('product')->whereIn('branch_id', $branches->modelKeys())->where('count', '>', 0)->get()->toBase();
        $people = $v->members()->where('status', 'active')->whereNotNull('branch_id')->get()->countBy('branch_id');
        $rows = $branches->map(fn (Branch $b): array => [
            ...$this->line($b), 'people' => $people->get($b->id, 0), 'pieces' => (int) $stock->where('branch_id', $b->id)->sum('count'), ...$this->answers($b),
        ]);
        $all = [(int) $rows->sum('took'), (int) $rows->sum('missed')];

        return [
            'branches' => array_values($rows->all()), 'hours' => $v->branch_hours, 'choices' => $this->rules->branchHours(),
            'numbers' => ['open' => $branches->where('open', true)->count(), 'waiting' => (int) $rows->sum('waiting'), 'inTime' => array_sum($all) === 0 ? null : (int) round(100 * $all[0] / array_sum($all)), 'soon' => $stock->filter(fn (BranchStock $s): bool => $this->state($s, $today) !== 'good')->count(), 'head' => $branches->isEmpty() ? 0 : Order::ofVendor($v->id)->whereNull('branch_id')->where('stage', 'sent')->count()],
            // What lies where, so nobody has to call round.
            'goods' => array_values($stock->groupBy('product_id')->map(fn (Collection $of): array => ['id' => (string) $of->firstOrFail()->product_id, 'name' => $of->firstOrFail()->product->name, 'all' => (int) $of->sum('count'), 'where' => array_values($of->groupBy('branch_id')->map(fn (Collection $here, string $id): array => ['name' => (string) $branches->find($id)?->name, 'count' => (int) $here->sum('count')])->sortByDesc('count')->all())])->sortBy('name')->all()),
        ];
    }

    /** @return array<string, mixed> */
    public function page(Branch $b, VendorMember $me): array
    {
        $country = Country::of($b->vendor->country);
        $today = $country->today();
        $stock = BranchStock::query()->with('product')->where('branch_id', $b->id)->where('count', '>', 0)->orderByRaw('ends_on asc nulls last')->orderBy('id')->get()->toBase();
        $weeks = array_map(fn (int $back): Carbon => now($country->timezone)->startOfWeek()->subWeeks($back), range(self::WEEKS - 1, 0));
        // Sold less what came back, before it was sent.
        $gone = DB::table('stock_moves')->join('branch_stock', 'branch_stock.id', '=', 'stock_moves.stock_id')->where('branch_stock.branch_id', $b->id)->whereIn('stock_moves.kind', ['sold', 'back'])->where('stock_moves.created_at', '>=', $weeks[0])->get(['branch_stock.product_id', 'stock_moves.amount', 'stock_moves.created_at']);
        $month = $gone->filter(fn (object $m): bool => Carbon::parse($m->created_at)->gte(now()->subDays(28)))->groupBy('product_id')->map(fn (Collection $of): int => max(0, -(int) $of->sum('amount')));

        return [
            'branch' => $this->line($b), 'may' => ['change' => $me->isAdmin(), 'bring' => true], 'numbers' => [
                'pieces' => (int) $stock->sum('count'), 'soon' => $stock->filter(fn (BranchStock $s): bool => $this->state($s, $today->toDateString()) !== 'good')->count(), ...$this->answers($b),
            ],
            'goods' => array_values($stock->groupBy('product_id')->map(function (Collection $of, string $id) use ($month, $today): array {
                $good = (int) $of->filter(fn (BranchStock $s): bool => in_array($this->state($s, $today->toDateString()), ['good', 'soon'], true))->sum('count');
                $sold = (int) ($month[$id] ?? 0);

                return ['id' => $id, 'name' => $of->firstOrFail()->product->name, 'unit' => ($of->firstOrFail()->product->shown ?? $of->firstOrFail()->product->wanted)['unit'], 'count' => (int) $of->sum('count'), 'sold' => $sold, 'lasts' => $sold === 0 ? null : (int) floor($good / $sold * 28),
                    'batches' => array_values($of->map(fn (BranchStock $s): array => ['id' => $s->id, 'batch' => $s->batch, 'ends' => $s->ends_on, 'count' => $s->count, 'state' => $this->state($s, $today->toDateString())])->all())];
            })->sortBy('name')->all()),
            'products' => array_values($b->vendor->products()->orderBy('name')->get()->map(fn (Product $p): array => ['id' => $p->id, 'name' => $p->name])->all()),
            'others' => array_values($b->vendor->branches()->whereKeyNot($b->id)->where('open', true)->get()->map(fn (Branch $o): array => ['id' => $o->id, 'name' => $o->name])->all()),
            'weeks' => ['labels' => array_map(fn (Carbon $w): string => $w->format('j M'), $weeks), 'values' => array_map(fn (Carbon $w): int => max(0, -(int) $gone->filter(fn (object $m): bool => Carbon::parse($m->created_at)->betweenIncluded($w, $w->copy()->endOfWeek()))->sum('amount')), $weeks)],
            'moves' => array_values(DB::table('stock_moves')->join('branch_stock', 'branch_stock.id', '=', 'stock_moves.stock_id')->join('products', 'products.id', '=', 'branch_stock.product_id')->where('branch_stock.branch_id', $b->id)->orderByDesc('stock_moves.id')->limit(20)->get(['stock_moves.*', 'branch_stock.batch', 'products.name as product'])
                ->map(fn (object $m): array => ['id' => (int) $m->id, 'kind' => $m->kind, 'amount' => (int) $m->amount, 'note' => $m->note, 'actor' => $m->actor, 'batch' => $m->batch, 'product' => $m->product, 'at' => Carbon::parse($m->created_at)->setTimezone($country->timezone)->format('j M, H:i')])->all()),
        ];
    }

    /** @return array{id: string, name: string, town: string, phone: string, places: list<string>, open: bool} */
    private function line(Branch $b): array
    {
        return ['id' => $b->id, 'name' => $b->name, 'town' => $b->town, 'phone' => $b->phone, 'places' => $b->places, 'open' => $b->open];
    }

    /** @return array{waiting: int, send: int, took: int, missed: int} The last 90 days */
    private function answers(Branch $b): array
    {
        $mine = fn () => Order::query()->where('branch_id', $b->id);

        return [
            'waiting' => $mine()->where('stage', 'sent')->count(), 'send' => $mine()->where('stage', 'accepted')->count(), 'took' => $mine()->where('accepted_at', '>=', now()->subDays(90))->count(),
            'missed' => Order::ofVendor($b->vendor_id)->where('created_at', '>=', now()->subDays(90))->whereJsonContains('tried', [['branch' => $b->id, 'late' => true]])->count(),
        ];
    }

    /** @return 'good'|'soon'|'ended'|'back' */
    private function state(BranchStock $s, string $today): string
    {
        return match (true) {
            NoticeDesk::calledBack($s->product_id, $s->batch ?: null) => 'back', $s->ends_on !== null && $s->ends_on < $today => 'ended',
            $s->ends_on !== null && $s->ends_on < Carbon::parse($today)->addDays(self::SOON)->toDateString() => 'soon', default => 'good',
        };
    }
}
