<?php

declare(strict_types=1);

namespace App\Delivery;

use App\Buying\Order;
use App\Country\Country;
use App\Shop\VendorMember;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/** Deliveries and machines for the office of the vendor, and what the centre sees of them. */
final readonly class DeliveryReport
{
    private const int WEEKS = 8;

    public function __construct(private DeliveryRules $rules) {}

    /** @return array<string, mixed> */
    public function page(VendorMember $me, ?string $branch): array
    {
        $v = $me->vendor;
        $country = Country::of($v->country);
        $at = $me->branch_id ?? $branch;
        $orders = $this->in(Order::query(), $v->id, $at)->with('branch')->whereNotNull('branch_id')->where('stage', 'accepted')->where(fn ($q) => $q->where('pay_way', '<>', 'first')->orWhere('pay_state', 'paid'))->orderByRaw('deliver_by asc nulls last')->orderBy('number')->limit(100)->get();
        $files = $this->in(Delivery::query(), $v->id, $at)->with(['order.branch', 'driver'])->where(fn ($q) => $q->whereIn('order_id', $orders->modelKeys())->orWhereIn('stage', ['on_way', 'back'])->orWhereNotNull('problem'))->get()->keyBy('order_id');
        // Came back, but goes out again: the order is on its way in the eyes of the centre.
        $again = $files->filter(fn (Delivery $d): bool => $d->order->stage === 'on_way' && in_array($d->stage, ['packed', 'loaded', 'back'], true))->map(fn (Delivery $d): Order => $d->order);
        $jobs = $this->in(SetupJob::query(), $v->id, $at)->with(['order', 'technician'])->where(fn ($q) => $q->where('stage', '<>', 'done')->orWhereNotNull('problem'))->orderBy('number')->limit(100)->get();
        $crew = $this->in(CrewMember::query(), $v->id, $at)->with('branch')->orderBy('created_at')->orderBy('id')->get();
        $cash = $this->in(Delivery::query(), $v->id, $at)->where('paid', 'cash')->whereNull('cash_in_at')->selectRaw('driver_id, sum(cash_cents) as total')->groupBy('driver_id')->pluck('total', 'driver_id');
        $row = fn (Order $o): array => $this->row($o, $files->get($o->id), $country);
        $problems = $files->filter(fn (Delivery $d): bool => $d->problem !== null || $d->stage === 'back');

        return [
            'numbers' => ['pack' => $orders->filter(fn (Order $o): bool => ($files->get($o->id)->stage ?? 'pick') === 'pick')->count(), 'ready' => $files->filter(fn (Delivery $d): bool => in_array($d->stage, ['packed', 'loaded'], true))->count(), 'road' => $files->where('stage', 'on_way')->count(), 'look' => $problems->count() + $jobs->filter(fn (SetupJob $j): bool => $j->stage === 'unsafe' || $j->problem !== null)->count()],
            'problems' => array_values($problems->map(fn (Delivery $d): array => ['id' => $d->id, 'order' => $d->order_id, 'number' => $d->order->number, 'centre' => $d->order->centre_name, 'words' => $d->problem ?? 'Came back: '.mb_strtolower($this->rules->title('why', (string) $d->why)), 'more' => $d->words, 'back' => $d->stage === 'back'])->all()),
            'plan' => array_values($orders->concat($again->values())->unique('id')->map($row)->all()),
            'road' => array_values($files->where('stage', 'on_way')->map(fn (Delivery $d): array => ['id' => $d->order_id, 'number' => $d->order->number, 'centre' => $d->order->centre_name, 'driver' => $d->driver?->name, 'left' => $this->time($d->left_at, $country), 'until' => $d->order->deliver_by])->all()),
            'jobs' => array_values($jobs->map(fn (SetupJob $j): array => ['id' => $j->id, 'number' => $j->number, 'order' => $j->order_id, 'product' => $j->product, 'centre' => $j->order->centre_name, 'stage' => $j->stage, 'day' => $j->day, 'who' => $j->technician_id, 'whoName' => $j->technician?->name, 'branch' => $j->branch_id, 'words' => $j->problem ?? ($j->stage === 'unsafe' ? $j->words : null)])->all()),
            'crew' => array_values($crew->map(fn (CrewMember $c): array => ['id' => $c->id, 'name' => $c->name, 'phone' => $c->phone, 'branch' => ['id' => $c->branch_id, 'name' => $c->branch->name], 'duties' => $c->duties, 'status' => $c->status === 'invited' && ! $c->mayEnter() ? 'late' : $c->status, 'cash' => (int) ($cash[$c->id] ?? 0)])->all()),
            'branches' => $me->branch_id === null ? $v->branches()->where('open', true)->get(['id', 'name', 'vendor_id'])->map(fn ($b): array => ['id' => $b->id, 'name' => $b->name])->values()->all() : [['id' => $me->branch_id, 'name' => (string) $me->branch?->name]],
            'at' => $at, 'today' => $country->today()->toDateString(), ...$this->numbers($v->id, $at, $country),
        ];
    }

    /** @return ?array<string, mixed> The way of one order. The code only for the centre, place and temperature only for the vendor */
    public function trip(Order $order, string $side): ?array
    {
        $d = Delivery::query()->with(['driver', 'items.line'])->where('order_id', $order->id)->first();

        if ($d === null || ($side === 'centre' && $d->trips === 0)) {
            return null;
        }

        $country = Country::of($order->vendor->country);
        $short = $d->items->filter(fn (DeliveryItem $i): bool => $i->fault !== null);

        return [
            'stage' => $side === 'centre' && in_array($d->stage, ['pick', 'packed', 'loaded'], true) ? 'back' : $d->stage, 'day' => $d->day, 'driver' => $side === 'centre' ? $d->driver?->firstName() : $d->driver?->name, 'boxes' => $d->boxes, 'cold' => $d->cold, 'trips' => $d->trips,
            'code' => $side === 'centre' && $d->stage === 'on_way' ? $d->code : null, 'why' => $d->why === null ? null : $this->rules->title('why', $d->why),
            'proof' => $d->proof, 'receiver' => $side === 'hq' ? null : $d->receiver, 'at' => $this->time($d->ended_at, $country), 'photo' => $d->photo && $side !== 'hq',
            'short' => array_values($short->map(fn (DeliveryItem $i): array => ['name' => $i->line->name, 'amount' => $i->amount - (int) $i->given, 'fault' => (string) $i->fault])->all()),
            'serials' => array_values($d->items->filter(fn (DeliveryItem $i): bool => $i->serials !== [])->map(fn (DeliveryItem $i): array => ['name' => $i->line->name, 'numbers' => $i->serials])->all()),
            ...($side === 'vendor' ? ['problem' => $d->problem, 'words' => $d->words, 'packer' => $d->packer, 'packed' => $this->time($d->packed_at, $country), 'left' => $this->time($d->left_at, $country), 'heard' => $d->heard_at !== null && $d->ended_at !== null && $d->ended_at->diffInMinutes($d->heard_at) > 5 ? $this->time($d->heard_at, $country) : null, 'spot' => $d->spot, 'temps' => array_values(array_filter([$d->temp_packed, $d->temp_left, $d->temp_door], fn (?float $t): bool => $t !== null)), 'paid' => $d->paid] : []),
        ];
    }

    /** @return list<array<string, mixed>> */
    public function machines(Order $order, string $side): array
    {
        return array_values(SetupJob::query()->with('technician')->where('order_id', $order->id)->orderBy('number')->get()->map(fn (SetupJob $j): array => [
            'id' => $j->id, 'number' => $j->number, 'product' => $j->product, 'stage' => $j->stage, 'day' => $j->day, 'who' => $side === 'centre' ? $j->technician?->firstName() : $j->technician?->name, 'serial' => $j->serial ?? $j->sent_serial, 'signed' => $j->isSigned(), 'words' => $j->stage === 'unsafe' ? $j->words : null,
            'code' => $side === 'centre' && in_array($j->stage, ['planned', 'unsafe'], true) ? $j->code : null, 'next' => $j->next_on,
        ])->all());
    }

    /** @return array<string, mixed> */
    public function certificate(SetupJob $j): array
    {
        abort_unless($j->stage === 'done', 404);
        $o = $j->order;
        $country = Country::of($o->vendor->country);

        return [
            'id' => $j->id, 'number' => $j->number, 'order' => $o->number, 'orderId' => $o->id, 'product' => $j->product, 'serial' => $j->serial, 'centre' => $o->centre_name, 'address' => $o->delivery['address'], 'vendor' => $o->vendor->name, 'company' => $o->vendor->company, 'phone' => $o->vendor->phone,
            'checks' => array_map(fn (array $c): array => ['title' => $c['title'], 'answer' => $j->checks[$c['key']] ?? 'not'], $this->rules->checks($j->radiation)), 'reading' => $j->reading, 'words' => $j->words, 'next' => $j->next_on, 'worker' => $j->worker, 'at' => $this->time($j->ended_at, $country),
            'signer' => $j->isSigned() ? $j->signer : null, 'how' => $j->proof, 'signed' => $j->isSigned() ? $this->time($j->signed_at, $country) : null, 'photo' => $j->photo,
        ];
    }

    /**
     * @template M of Model
     *
     * @param  Builder<M>  $all
     * @return Builder<M>
     */
    private function in(Builder $all, string $vendor, ?string $branch): Builder
    {
        return $all->where('vendor_id', $vendor)->when($branch, fn (Builder $b, string $id): Builder => $b->where('branch_id', $id));
    }

    /** @return array<string, mixed> */
    private function row(Order $o, ?Delivery $d, Country $country): array
    {
        return ['id' => $o->id, 'number' => $o->number, 'centre' => $o->centre_name, 'branch' => $o->branch_id, 'branchName' => $o->branch?->name, 'until' => $o->deliver_by, 'late' => $o->deliver_by !== null && $o->deliver_by < $country->today()->toDateString(), 'stage' => $d->stage ?? 'pick', 'day' => $d?->day, 'driver' => $d?->driver_id, 'driverName' => $d?->driver?->name, 'cold' => $d !== null && $d->cold, 'boxes' => $d->boxes ?? 0];
    }

    /**
     * No list of the best and the worst driver: a road, a gate or a sick person decides too often.
     *
     * @return array<string, mixed>
     */
    private function numbers(string $vendor, ?string $at, Country $country): array
    {
        $weeks = array_map(fn (int $back): Carbon => now($country->timezone)->startOfWeek()->subWeeks($back), range(self::WEEKS - 1, 0));
        $done = $this->in(Delivery::query(), $vendor, $at)->whereNotNull('ended_at')->where('ended_at', '>=', $weeks[0])->get(['id', 'stage', 'trips', 'ended_at', 'why', 'proof']);
        $of = fn (Carbon $w) => $done->filter(fn (Delivery $d): bool => $d->stage === 'done' && $d->ended_at !== null && $d->ended_at->betweenIncluded($w, $w->copy()->endOfWeek()));
        $given = $done->where('stage', 'done');

        return [
            'weeks' => ['labels' => array_map(fn (Carbon $w): string => $w->format('j M'), $weeks), 'first' => array_map(fn (Carbon $w): int => $of($w)->filter(fn (Delivery $d): bool => $d->trips <= 1)->count(), $weeks), 'later' => array_map(fn (Carbon $w): int => $of($w)->filter(fn (Delivery $d): bool => $d->trips > 1)->count(), $weeks)],
            'rates' => ['given' => $given->count(), 'first' => $given->filter(fn (Delivery $d): bool => $d->trips <= 1)->count(), 'code' => $given->where('proof', 'code')->count()],
            'whys' => array_values($done->whereNotNull('why')->countBy('why')->sortDesc()->map(fn (int $n, string $why): array => ['name' => $this->rules->title('why', $why), 'value' => $n])->all()),
        ];
    }

    private function time(?Carbon $at, Country $country): ?string
    {
        return $at?->copy()->setTimezone($country->timezone)->format('D j M, H:i');
    }
}
