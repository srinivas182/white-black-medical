<?php

declare(strict_types=1);

namespace App\Shop;

use App\Activity\ActivityLog;
use App\Country\Country;
use App\Identity\HqMember;
use App\Packages\VendorPlan;
use App\Refusal;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

/** Do the first vendors do what they promise? Numbers only: HQ does not see here who bought, nor what. */
final readonly class FirstOrders
{
    /** The newest shops, with one question about paying for each. */
    private const int SHOWN = 40;

    /** Fewer orders say nothing about a vendor. */
    private const int JUDGE = 5;

    /** The fault of the vendor. "Not needed" and "cancelled" are not. */
    private const string FAULTS = "('broken', 'wrong', 'missing', 'fault')";

    public function __construct(private VendorPlan $plan, private Catalogue $catalogue, private VendorMoney $money, private ActivityLog $log) {}

    /** @return array<string, mixed> */
    public function page(bool $mayTry, string $find = ''): array
    {
        $first = $this->plan->goals['orders']['of'];
        $open = Vendor::query()->where('stage', 'active')->when($find !== '', fn ($q) => $q->where('name', 'ilike', '%'.addcslashes($find, '%_\\').'%'));
        $vendors = (clone $open)->orderByDesc('decided_at')->orderBy('id')->limit(self::SHOWN)->get();
        $ids = array_values($vendors->map(fn (Vendor $v): string => $v->id)->all());

        return [
            'goals' => $this->goals(), 'first' => $first, 'aims' => $this->aims($this->judge($this->orders()->orderBy('number')->limit($first))->first()), 'mayTry' => $mayTry,
            'vendors' => $this->vendors($vendors, $ids), 'more' => max(0, $open->count() - self::SHOWN), 'find' => $find, 'weeks' => $this->weeks(),
            'why' => array_values(DB::table('order_returns as r')->joinSub($this->orders()->select('orders.id'), 'o', 'o.id', '=', 'r.order_id')->where('r.stage', '<>', 'withdrawn')->groupBy('r.reason')->selectRaw('r.reason as name, count(*)::int as value')->orderByDesc('value')->orderBy('name')->get()->map(fn (stdClass $r): array => (array) $r)->all()),
        ];
    }

    /** @return list<array<string, mixed>> For the vendor: its own newest orders against the aims */
    public function own(Vendor $vendor): array
    {
        return $this->aims($this->judge($this->orders()->where('vendor_id', $vendor->id)->orderByDesc('number')->limit($this->plan->goals['orders']['of']))->first());
    }

    /** What came out of one step of the trial order. A new line each time, so the first failure stays. */
    public function tried(Vendor $vendor, string $step, bool $ok, string $words, string $key, HqMember $by): void
    {
        VendorMember::query()->where(['vendor_id' => $vendor->id, 'account_id' => $by->account_id])->exists() && throw new Refusal('You work for this vendor. Somebody else at HQ has to write this down.');
        DB::transaction(function () use ($vendor, $step, $ok, $words, $key, $by): void {
            $fresh = DB::table('vendor_trials')->insertOrIgnore(['id' => (string) str()->uuid7(), 'vendor_id' => $vendor->id, 'step' => $step, 'ok' => $ok, 'words' => $words, 'by' => $by->name, 'key' => $key, 'created_at' => now()]);
            $fresh === 1 && $this->log->hq($by, 'vendor.tried', ['vendor' => $vendor->name, 'step' => $step, 'ok' => $ok ? 'yes' : 'no']);
        });
    }

    /** Orders of real centres. */
    private function orders(): Builder
    {
        return DB::table('orders')->whereNotIn('for_centre_id', DB::table('centres')->whereNotNull('practice_of')->select('id'));
    }

    /**
     * One row per vendor, or one for all of them. The times are given from outside, so nothing depends on the clock of the database.
     *
     * @return Collection<int, stdClass>
     */
    private function judge(Builder $orders, bool $each = false): Collection
    {
        $now = now();
        $today = Carbon::now(Country::zone())->toDateString();

        return DB::query()->fromSub($orders->select('orders.*'), 'o')
            ->selectRaw(($each ? 'o.vendor_id, ' : '')."count(*)::int as orders,
                count(*) filter (where o.accepted_at is not null or o.stage = 'refused' or coalesce(o.ended_at, ?) > o.answer_by)::int as answered_of, count(*) filter (where o.accepted_at <= o.answer_by or (o.stage = 'refused' and o.ended_at <= o.answer_by))::int as answered,
                count(*) filter (where o.deliver_by is not null and (o.received_at is not null or (o.stage in ('accepted', 'on_way') and o.deliver_by < ?)))::int as arrived_of, count(*) filter (where (o.received_at at time zone ?)::date <= o.deliver_by)::int as arrived,
                count(*) filter (where o.received_at is not null)::int as clean_of, count(*) filter (where o.received_at is not null and not exists (select 1 from order_returns r where r.order_id = o.id and r.stage <> 'withdrawn' and r.reason in ".self::FAULTS.'))::int as clean', [$now, $today, Country::zone()])
            ->when($each, fn ($q) => $q->groupBy('o.vendor_id'))->get();
    }

    /** @return list<array<string, mixed>> */
    private function aims(?stdClass $n): array
    {
        return array_map(fn (array $a): array => [...$a, 'of' => (int) ($n->{"{$a['key']}_of"} ?? 0), 'good' => (int) ($n->{$a['key']} ?? 0)], $this->plan->aims);
    }

    /** @return list<array{key: string, title: string, of: int, now: int}> */
    private function goals(): array
    {
        $n = $this->orders()->whereNotNull('received_at')->selectRaw('count(*)::int as orders, count(distinct vendor_id)::int as vendors, count(distinct branch_id)::int as branches')->first();
        $now = ['orders' => $n->orders ?? 0, 'vendors' => $n->vendors ?? 0, 'branches' => $n->branches ?? 0, 'returns' => DB::table('order_returns as r')->joinSub($this->orders()->select('orders.id'), 'o', 'o.id', '=', 'r.order_id')->whereIn('r.stage', ['settled', 'closed'])->count()];

        return array_values(array_map(fn (array $g): array => [...$g, 'now' => (int) ($now[$g['key']] ?? 0)], $this->plan->goals));
    }

    /**
     * @param  Collection<int, Vendor>  $vendors
     * @param  list<string>  $ids
     * @return list<array<string, mixed>>
     */
    private function vendors(Collection $vendors, array $ids): array
    {
        // The newest orders of each: who has become better, stands better.
        $newest = DB::query()->fromSub($this->orders()->whereIn('vendor_id', $ids)->selectRaw('orders.*, row_number() over (partition by vendor_id order by number desc) as nth'), 'orders')->where('nth', '<=', $this->plan->goals['orders']['of']);
        $judged = $this->judge($newest, true)->keyBy('vendor_id');
        $ever = $this->orders()->whereIn('vendor_id', $ids)->groupBy('vendor_id')->selectRaw('vendor_id, count(*)::int as n')->pluck('n', 'vendor_id');
        $products = $this->catalogue->open()->toBase()->whereIn('vendor_id', $ids)->groupBy('vendor_id')->selectRaw('vendor_id, count(*)::int as n')->pluck('n', 'vendor_id');
        $branches = DB::table('vendor_branches')->whereIn('vendor_id', $ids)->where('open', true)->groupBy('vendor_id')->selectRaw('vendor_id, count(*)::int as n')->pluck('n', 'vendor_id');
        $trials = DB::table('vendor_trials')->whereIn('vendor_id', $ids)->orderBy('created_at')->orderBy('id')->get()->groupBy('vendor_id');

        $rows = $vendors->map(function (Vendor $v) use ($judged, $ever, $products, $branches, $trials): array {
            $aims = $this->aims($judged->get($v->id));
            $under = fn (string $key): bool => ($a = array_column($aims, null, 'key')[$key])['of'] >= self::JUDGE && $a['good'] * 100 < $a['aim'] * $a['of'];
            // The newest line of each step counts.
            $done = ($trials->get($v->id) ?? collect())->keyBy('step');
            $trial = array_map(fn (array $s): array => [...$s, 'done' => ($t = $done->get($s['key'])) === null ? null : ['ok' => $t->ok, 'words' => $t->words, 'by' => $t->by, 'day' => Carbon::parse($t->created_at)->setTimezone(Country::zone())->toDateString()]], $this->plan->trial);
            $orders = (int) ($ever[$v->id] ?? 0);

            return [
                'id' => $v->id, 'name' => $v->name, 'town' => $v->town, 'opened' => ($v->decided_at ?? $v->created_at)->copy()->setTimezone(Country::zone())->toDateString(), 'branches' => (int) ($branches[$v->id] ?? 0), 'products' => (int) ($products[$v->id] ?? 0), 'orders' => $orders, 'aims' => $aims, 'trial' => $trial,
                'troubles' => array_keys(array_filter([
                    'answer' => $under('answered'), 'late' => $under('arrived'), 'faults' => $under('clean'), 'money' => $this->money->ways($v) === [], 'product' => ! isset($products[$v->id]),
                    'trial' => count(array_filter($trial, fn (array $s): bool => $s['done'] !== null && $s['done']['ok'])) < count($trial), 'quiet' => $orders === 0 && ($v->decided_at ?? $v->created_at)->lt(now()->subDays($this->plan->quietDays)),
                ])),
            ];
        });

        return array_values($rows->sortBy(fn (array $r): string => sprintf('%02d', 20 - count($r['troubles'])).$r['name'])->all());
    }

    /** @return array{labels: list<string>, ordered: list<int>, arrived: list<int>} */
    private function weeks(): array
    {
        $weeks = array_map(fn (int $back): Carbon => Carbon::now(Country::zone())->startOfWeek()->subWeeks($back), range(7, 0));
        $from = $weeks[0]->copy()->utc();
        $ordered = $this->orders()->where('created_at', '>=', $from)->selectRaw("to_char(date_trunc('week', created_at at time zone ?), 'YYYY-MM-DD') as week, count(*)::int as n", [Country::zone()])->groupByRaw('1')->pluck('n', 'week');
        $arrived = $this->orders()->where('received_at', '>=', $from)->selectRaw("to_char(date_trunc('week', received_at at time zone ?), 'YYYY-MM-DD') as week, count(*)::int as n", [Country::zone()])->groupByRaw('1')->pluck('n', 'week');

        return ['labels' => array_map(fn (Carbon $w): string => $w->format('j M'), $weeks), 'ordered' => array_map(fn (Carbon $w): int => (int) ($ordered[$w->toDateString()] ?? 0), $weeks), 'arrived' => array_map(fn (Carbon $w): int => (int) ($arrived[$w->toDateString()] ?? 0), $weeks)];
    }
}
