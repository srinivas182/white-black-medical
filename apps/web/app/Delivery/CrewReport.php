<?php

declare(strict_types=1);

namespace App\Delivery;

use App\Buying\Order;
use App\Buying\OrderDesk;
use App\Buying\OrderReturn;
use App\Country\Country;
use App\Identity\Account;
use App\Safety\NoticeDesk;
use App\Service\Loan;
use App\Service\ServiceJob;
use App\Shop\Catalogue;
use App\Shop\Product;
use App\Updates\Updates;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/** What a phone of the crew shows. No prices, only what is to collect at the door. No other route than the own one. */
final readonly class CrewReport
{
    public const string UPDATE = 'delivery-app';

    public function __construct(private Updates $updates, private Catalogue $catalogue) {}

    /** @return list<array<string, mixed>> */
    public function places(Account $account): array
    {
        return array_values(CrewMember::query()->with(['vendor', 'branch'])->where('account_id', $account->id)->get()->filter(fn (CrewMember $c): bool => $c->mayEnter() && $this->isOpenFor($c))->map(fn (CrewMember $c): array => ['id' => $c->id, 'vendor' => $c->vendor->name, 'branch' => $c->branch->name, 'duties' => $c->duties])->all());
    }

    /** @return list<string> Vendors whose invitation is over */
    public function ended(Account $account): array
    {
        return array_values(CrewMember::query()->with('vendor')->where(['account_id' => $account->id, 'status' => 'invited'])->get()->reject(fn (CrewMember $c): bool => $c->mayEnter())->map(fn (CrewMember $c): string => $c->vendor->name)->all());
    }

    /** Taken back by HQ: what is on the road can still be finished. */
    public function isOpenFor(CrewMember $me): bool
    {
        return $this->updates->has(self::UPDATE, $me->vendor) || $this->stops($me)->where('stage', 'on_way')->exists() || $this->jobsOf($me)->exists() || $this->serviceOf($me)->exists() || $this->loansOf($me)->exists() || $this->goodsOf($me)->exists();
    }

    public function isNew(CrewMember $me): bool
    {
        return $this->updates->has(self::UPDATE, $me->vendor);
    }

    /** @return array<string, mixed> */
    public function home(CrewMember $me): array
    {
        $country = Country::of($me->vendor->country);
        $first = $country->today()->copy()->subDays(6);
        $start = Carbon::parse($first->toDateString(), $country->timezone)->utc();
        $ends = match (true) {
            $me->does(CrewMember::DRIVER) => Delivery::query()->where(['driver_id' => $me->id, 'stage' => 'done'])->where('ended_at', '>=', $start)->pluck('ended_at'),
            $me->does(CrewMember::TECHNICIAN) => SetupJob::query()->where(['technician_id' => $me->id, 'stage' => 'done'])->where('ended_at', '>=', $start)->pluck('ended_at'),
            default => Delivery::query()->where('branch_id', $me->branch_id)->where('packed_at', '>=', $start)->pluck('packed_at'),
        };
        $days = array_map(fn (int $i): Carbon => $first->copy()->addDays($i), range(0, 6));

        return [
            'me' => $me->firstName(), 'vendor' => $me->vendor->name, 'branch' => $me->branch->name, 'office' => $me->branch->phone, 'duties' => $me->duties, 'new' => $this->isNew($me),
            'numbers' => [
                'pick' => $me->does(CrewMember::WAREHOUSE) && $this->isNew($me) ? $this->toPick($me)->count() : null, 'load' => $me->does(CrewMember::DRIVER) && $this->isNew($me) ? Route::toLoad($me)->count() : null,
                'stops' => $me->does(CrewMember::DRIVER) ? $this->stops($me)->count() : null, 'jobs' => $me->does(CrewMember::TECHNICIAN) ? $this->jobsOf($me)->count() : null, 'work' => $me->does(CrewMember::TECHNICIAN) ? $this->serviceOf($me)->count() : null,
                'errands' => $me->does(CrewMember::DRIVER) || $me->does(CrewMember::TECHNICIAN) ? $this->loansOf($me)->count() + $this->goodsOf($me)->count() : null,
            ],
            'week' => ['labels' => array_map(fn (Carbon $d): string => $d->format('D'), $days), 'values' => array_map(fn (Carbon $d): int => $ends->filter(fn (?Carbon $e): bool => $e?->copy()->setTimezone($country->timezone)->toDateString() === $d->toDateString())->count(), $days)],
        ];
    }

    /** @return list<array<string, mixed>> */
    public function picks(CrewMember $me): array
    {
        $files = Delivery::query()->where('branch_id', $me->branch_id)->get()->keyBy('order_id');

        return array_values($this->toPick($me)->withCount('lines')->orderByRaw('deliver_by asc nulls last')->orderBy('number')->limit(100)->get()->map(function (Order $o) use ($files): array {
            $file = $files->get($o->id);

            return ['id' => $o->id, 'number' => $o->number, 'centre' => $o->centre_name, 'lines' => (int) $o->getAttribute('lines_count'), 'until' => $o->deliver_by, 'day' => $file?->day, 'begun' => $file !== null && $file->items()->where('found', '>', 0)->exists(), 'cold' => $file !== null && $file->cold, 'problem' => $file?->problem];
        })->all());
    }

    /** @return array<string, mixed> */
    public function pick(Delivery $d): array
    {
        $d->loadMissing(['order', 'items.line']);
        $photos = Product::query()->with('vendor')->whereKey($d->items->pluck('line.product_id'))->get()->mapWithKeys(fn (Product $p): array => [$p->id => $this->catalogue->line($p)['photo']]);

        return [
            'id' => $d->order_id, 'number' => $d->order->number, 'centre' => $d->order->centre_name, 'until' => $d->order->deliver_by, 'day' => $d->day, 'cold' => $d->cold, 'problem' => $d->problem, 'stage' => $d->stage, 'boxes' => $d->boxes, 'label' => $d->label(),
            'items' => array_values($d->items->map(fn (DeliveryItem $i): array => ['id' => $i->id, 'name' => $i->line->name, 'code' => $i->line->code, 'unit' => $i->line->unit, 'photo' => $photos[$i->line->product_id] ?? null, 'batch' => $i->batch, 'ends' => $i->ends_on, 'amount' => $i->amount, 'found' => $i->found, 'machine' => $i->machine, 'serials' => $i->serials, 'counted' => $i->stock_id !== null, 'sterile' => $i->line->sterile])->all()),
        ];
    }

    /** @return array<string, mixed> The whole day of a driver, so the phone can keep it for a road without internet */
    public function route(CrewMember $me): array
    {
        $country = Country::of($me->vendor->country);
        $since = Carbon::parse($country->today()->toDateString(), $country->timezone)->utc();
        $with = ['order.vendor', 'order.returns', 'items.line'];

        return [
            'toLoad' => $this->isNew($me) ? array_values(Route::toLoad($me)->with(['order'])->orderBy('day')->orderBy('packed_at')->limit(60)->get()->map(fn (Delivery $d): array => ['id' => $d->id, 'number' => $d->order->number, 'centre' => $d->order->centre_name, 'boxes' => $d->boxes, 'cold' => $d->cold, 'day' => $d->day, 'mine' => $d->driver_id !== null])->all()) : [],
            'stops' => array_values($this->stops($me)->with($with)->orderBy('place')->orderBy('id')->get()->map($this->stop(...))->all()),
            'done' => array_values(Delivery::query()->with('order')->where('driver_id', $me->id)->whereIn('stage', ['done', 'back'])->where('ended_at', '>=', $since)->orderByDesc('ended_at')->limit(60)->get()->map(fn (Delivery $d): array => ['id' => $d->id, 'number' => $d->order->number, 'centre' => $d->order->centre_name, 'given' => $d->stage === 'done', 'proof' => $d->proof, 'why' => $d->why, 'at' => $d->ended_at?->copy()->setTimezone($country->timezone)->format('H:i')])->all()),
            'cash' => (int) Delivery::query()->where(['driver_id' => $me->id, 'paid' => 'cash'])->whereNull('cash_in_at')->sum('cash_cents'),
        ];
    }

    /** @return list<array<string, mixed>> */
    public function jobs(CrewMember $me): array
    {
        $setup = $this->jobsOf($me)->with('order')->orderBy('day')->orderBy('number')->limit(60)->get()->toBase()->map(function (SetupJob $j): array {
            $door = $j->order->delivery;

            return ['id' => $j->id, 'number' => $j->number, 'order' => $j->order->number, 'product' => $j->product, 'centre' => $j->order->centre_name, 'address' => $door['address'], 'person' => $door['person'], 'phone' => $door['phone'], 'note' => $door['note'], 'day' => $j->day, 'unsafe' => $j->stage === 'unsafe', 'words' => $j->words, 'sent' => $j->sent_serial, 'radiation' => $j->radiation, 'before' => (object) $j->checks];
        });

        return array_values($setup->all());
    }

    /** @return list<array<string, mixed>> Repairs and services. An own list: an app from before this release does not know them */
    public function work(CrewMember $me): array
    {
        return array_values($this->serviceOf($me)->orderBy('day')->orderBy('number')->limit(60)->get()->toBase()->map(fn (ServiceJob $j): array => ['id' => $j->id, 'number' => $j->number, 'order' => $j->number, 'product' => $j->product, 'centre' => $j->centre_name, 'address' => $j->door['address'], 'person' => $j->door['person'], 'phone' => $j->door['phone'], 'note' => $j->door['note'], 'day' => $j->day, 'unsafe' => in_array('no', $j->checks, true), 'words' => $j->words, 'sent' => $j->sent_serial, 'radiation' => $j->radiation, 'before' => (object) $j->checks, 'kind' => $j->kind, 'asked' => $j->asked_words, 'data' => $j->keeps_data, 'away' => $j->away_at !== null])->all());
    }

    /** @return list<array<string, mixed>> Goods to fetch, and loan machines to bring or to fetch. No price stands there */
    public function errands(CrewMember $me): array
    {
        $loans = $this->loansOf($me)->with(['machine', 'job'])->get()->toBase()->map(fn (Loan $l): array => ['id' => $l->id, 'kind' => $l->stage === 'agreed' ? 'loan_out' : 'loan_back', 'number' => $l->number, 'title' => $l->machine->name, 'serial' => $l->machine->serial, 'items' => [], 'why' => null, 'centre' => $l->job->centre_name, ...$l->job->door, 'day' => $l->day, 'data' => $l->machine->keeps_data && $l->stage === 'out', 'before' => $l->stage === 'out' ? $l->out_state : null]);
        $goods = $this->goodsOf($me)->with('order')->get()->toBase()->map(fn (OrderReturn $r): array => ['id' => $r->id, 'kind' => 'return', 'number' => $r->order->number, 'title' => implode(', ', array_map(fn (array $i): string => "{$i['amount']} × {$i['name']}", $r->lines)), 'serial' => null, 'items' => array_map(fn (array $i): array => ['name' => $i['name'], 'amount' => $i['amount']], $r->lines), 'why' => $r->reason, 'centre' => $r->order->centre_name, ...$r->order->delivery, 'day' => $r->day, 'data' => false, 'before' => null]);

        return array_values($loans->concat($goods)->sortBy(fn (array $e): string => $e['day'].$e['address'])->all());
    }

    /** @return array<string, mixed> */
    private function stop(Delivery $d): array
    {
        $o = $d->order;
        $door = $o->delivery;
        $toPay = $o->pay_way === 'delivery' ? OrderDesk::toPay($o) : 0;

        return [
            'id' => $d->id, 'number' => $o->number, 'centre' => $o->centre_name, 'address' => $door['address'], 'person' => $door['person'], 'phone' => $door['phone'], 'note' => $door['note'], 'boxes' => $d->boxes, 'cold' => $d->cold, 'away' => $d->stage === 'on_way', 'until' => $o->deliver_by, 'trips' => $d->trips,
            // The one amount that a driver sees.
            'collect' => $toPay > 0 ? $toPay : null,
            'stop' => match (true) {
                in_array($o->stage, Order::ENDED, true) => 'This order was cancelled. Bring it back.',
                $d->items->contains(fn (DeliveryItem $i): bool => NoticeDesk::calledBack($i->line->product_id, $i->batch ?: null)) => 'A batch in it was called back. Bring it back.',
                default => null,
            },
            'items' => array_values($d->items->map(fn (DeliveryItem $i): array => ['id' => $i->id, 'name' => $i->line->name, 'unit' => $i->line->unit, 'amount' => $i->amount, 'serials' => $i->serials])->all()),
        ];
    }

    /** @return Builder<Order> */
    private function toPick(CrewMember $me): Builder
    {
        return Order::ofVendor($me->vendor_id)->where('branch_id', $me->branch_id)->where('stage', 'accepted')->where(fn ($q) => $q->where('pay_way', '<>', 'first')->orWhere('pay_state', 'paid'))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('deliveries')->whereColumn('deliveries.order_id', 'orders.id')->whereColumn('deliveries.branch_id', 'orders.branch_id')->where('deliveries.stage', '<>', 'pick'));
    }

    /** @return Builder<Delivery> */
    private function stops(CrewMember $me): Builder
    {
        return Delivery::query()->where('driver_id', $me->id)->whereIn('stage', ['loaded', 'on_way']);
    }

    /** @return Builder<SetupJob> */
    private function jobsOf(CrewMember $me): Builder
    {
        return SetupJob::query()->where('technician_id', $me->id)->whereIn('stage', ['planned', 'unsafe']);
    }

    /** @return Builder<ServiceJob> */
    private function serviceOf(CrewMember $me): Builder
    {
        return ServiceJob::query()->where(['technician_id' => $me->id, 'stage' => 'planned']);
    }

    /** @return Builder<Loan> */
    private function loansOf(CrewMember $me): Builder
    {
        return Loan::query()->where('crew_id', $me->id)->whereIn('stage', ['agreed', 'out'])->whereNotNull('day');
    }

    /** @return Builder<OrderReturn> */
    private function goodsOf(CrewMember $me): Builder
    {
        return OrderReturn::query()->where(['collector_id' => $me->id, 'stage' => 'agreed'])->whereNull('taken_at');
    }
}
