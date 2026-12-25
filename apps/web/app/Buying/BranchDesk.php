<?php

declare(strict_types=1);

namespace App\Buying;

use App\Country\Country;
use App\Identity\HqMember;
use App\Refusal;
use App\Shop\Branch;
use App\Shop\StockBook;
use App\Shop\VendorLog;
use App\Shop\VendorMember;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Which branch of a vendor sends an order. The vendor stays the same, so price, account and promise do too:
 * inside one vendor an order can move by itself. To another vendor only the centre can move it, see LateDesk.
 */
final readonly class BranchDesk
{
    public function __construct(private OrderRules $rules, private OrderTalk $talk, private StockBook $stock, private VendorLog $log) {}

    /** A new order goes to the best branch at once. */
    public function start(Order $order): void
    {
        $order->loadMissing(['vendor', 'lines']);
        Branch::query()->where(['vendor_id' => $order->vendor_id, 'open' => true])->exists() && $this->toNext($order);
    }

    /** "We cannot." A new order goes to the next branch. A promised one goes to head office: it has to be kept. */
    public function pass(Order $order, string $why, VendorMember $by): void
    {
        $order = $this->fresh($order, ['sent', 'accepted']);
        $name = ($order->branch ?? throw new Refusal('This order is with head office already.'))->name;
        $this->log->add($order->vendor_id, $by, 'order.passed', ['number' => (string) $order->number, 'branch' => $name, 'why' => $why]);

        if ($order->stage === 'sent') {
            $this->toNext($this->without($order, $why));

            return;
        }

        $this->stock->putBack($order, $by->name);
        $this->toHead($this->without($order, $why));
    }

    /** Head office chooses, or HQ when nobody has answered in time. */
    public function hand(Order $order, Branch $to, VendorMember|HqMember $by): void
    {
        $order = $this->fresh($order, $by instanceof HqMember ? ['sent'] : ['sent', 'accepted']);

        if ($to->vendor_id !== $order->vendor_id || ! $to->open) {
            throw new Refusal('This branch cannot take it.');
        }

        if ($to->id === $order->branch_id && ($order->branch_by === null || $order->branch_by->isFuture())) {
            throw new Refusal('The order is there already.');
        }

        if (! $this->stock->hasAll($to, $order)) {
            throw new Refusal("{$to->name} does not have all of it. Choose another one, or move the goods first.");
        }

        if ($order->stage === 'accepted') {
            $this->stock->putBack($order, $by->name);
        }

        $order->branch_id !== null && $order->branch_id !== $to->id && $order = $this->without($order, 'Head office chose another branch');
        $this->give($order, $to);
        $order->stage === 'accepted' && $this->stock->take($order, $by->name);
        $this->log->add($order->vendor_id, $by, 'order.handed', ['number' => (string) $order->number, 'branch' => $to->name]);
        $this->talk->toBranch($order, $by instanceof HqMember ? News::HqGaveIt : News::HeadOfficeGaveIt);
    }

    /** Called every five minutes. */
    public function moveLate(): int
    {
        $moved = 0;

        foreach (Order::query()->where('stage', 'sent')->whereNotNull('branch_id')->where('branch_by', '<', now())->pluck('id') as $id) {
            try {
                $moved += DB::transaction(function () use ($id): int {
                    $order = Order::query()->with(['vendor', 'lines', 'branch'])->lockForUpdate()->findOrFail((string) $id);

                    if ($order->stage !== 'sent' || $order->branch === null || $order->branch_by === null || $order->branch_by->isFuture()) {
                        return 0;
                    }

                    $this->log->add($order->vendor_id, null, 'order.moved', ['number' => (string) $order->number, 'branch' => $order->branch->name]);
                    $this->toNext($this->without($order, 'No answer in time', true));

                    return 1;
                });
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $moved;
    }

    /** First who delivers there, then who has least to do, then who has most of it. Only who has all of it. */
    private function toNext(Order $order): void
    {
        $tried = array_column($order->tried, 'branch');
        $address = $order->delivery['address'];
        $next = Branch::query()->where(['vendor_id' => $order->vendor_id, 'open' => true])->whereKeyNot($tried)->get()->toBase()
            ->filter(fn (Branch $b): bool => $this->stock->hasAll($b, $order))
            ->sortBy([fn (Branch $a, Branch $b): int => $b->servesAddress($address) <=> $a->servesAddress($address), fn (Branch $a, Branch $b): int => $this->busy($a) <=> $this->busy($b), fn (Branch $a, Branch $b): int => $this->stock->pieces($b, $order) <=> $this->stock->pieces($a, $order), fn (Branch $a, Branch $b): int => $a->name <=> $b->name])->first();

        if ($next === null) {
            $this->toHead($order);

            return;
        }

        $this->give($order, $next);
        $tried === [] || $this->talk->toBranch($order, News::CameToYou);
    }

    private function toHead(Order $order): void
    {
        $order->update(['branch_id' => null, 'branch_by' => null]);
        $order->unsetRelation('branch');
        $this->talk->toBranch($order, News::NobodyTookIt);
    }

    private function give(Order $order, Branch $to): void
    {
        $country = Country::of($order->vendor->country);
        $order->update(['branch_id' => $to->id, 'branch_by' => $order->stage === 'sent' ? $this->rules->workHoursEnd($order->vendor->branch_hours, $country) : null]);
        $order->setRelation('branch', $to);
    }

    private function without(Order $order, string $why, bool $late = false): Order
    {
        $order->update(['tried' => [...$order->tried, ['branch' => (string) $order->branch_id, 'name' => (string) $order->branch?->name, 'why' => $why, 'late' => $late, 'at' => now()->toIso8601String()]]]);

        return $order;
    }

    private function busy(Branch $b): int
    {
        return Order::query()->where('branch_id', $b->id)->whereIn('stage', ['sent', 'accepted'])->count();
    }

    /** @param  list<string>  $stages */
    private function fresh(Order $order, array $stages): Order
    {
        $order = Order::query()->with(['vendor', 'lines', 'branch'])->lockForUpdate()->findOrFail($order->id);

        return in_array($order->stage, $stages, true) ? $order : throw new Refusal('This order has moved on. Look at it again.');
    }
}
