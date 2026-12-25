<?php

declare(strict_types=1);

namespace App\Delivery;

use App\Buying\News;
use App\Buying\Order;
use App\Buying\OrderTalk;
use App\Centres\StaffMember;
use App\Refusal;
use App\Shop\VendorLog;
use App\Shop\VendorMember;
use Illuminate\Support\Carbon;

/** The office: who drives when, what came back, and the cash. */
final readonly class Planning
{
    public function __construct(private Packing $packing, private VendorLog $log, private OrderTalk $talk) {}

    public function plan(Order $order, ?CrewMember $driver, string $day, VendorMember $by): void
    {
        $order = Order::ofVendor($by->vendor_id)->with(['vendor', 'lines'])->lockForUpdate()->findOrFail($order->id);

        if ($order->branch_id === null || ! in_array($order->stage, ['accepted', 'on_way'], true)) {
            throw new Refusal($order->branch_id === null ? 'Give the order to a branch first.' : 'This order does not need a driver now.');
        }

        if ($driver !== null && ($driver->branch_id !== $order->branch_id || $driver->status === 'stopped' || ! $driver->does(CrewMember::DRIVER))) {
            throw new Refusal('Choose a driver of this branch.');
        }

        $delivery = $this->packing->fileOf($order);

        if (! in_array($delivery->stage, ['pick', 'packed', 'back'], true)) {
            throw new Refusal('It is in the van already.');
        }

        // The same boxes go out once more.
        $delivery->update(['driver_id' => $driver?->id, 'day' => $day, ...($delivery->stage === 'back' ? ['stage' => 'packed', 'problem' => null, 'place' => 0] : [])]);
        $this->log->add($order->vendor_id, $by, 'delivery.planned', ['number' => (string) $order->number, 'day' => Carbon::parse($day)->format('j M'), 'driver' => $driver->name ?? 'any driver']);
    }

    /** Counted together. The sum has to be the one on the screen. */
    public function takeCash(CrewMember $driver, int $total, VendorMember $by): void
    {
        $open = Delivery::query()->where(['driver_id' => $driver->id, 'paid' => 'cash'])->whereNull('cash_in_at')->lockForUpdate()->get();

        if ($open->isEmpty() || (int) $open->sum('cash_cents') !== $total) {
            throw new Refusal('The sum has changed. Count it again.');
        }

        Delivery::query()->whereKey($open->modelKeys())->update(['cash_in_at' => now()]);
        $this->log->add($driver->vendor_id, $by, 'delivery.cash', ['person' => $driver->name, 'total' => (string) $total]);
    }

    /** A person has looked at it and solved it another way. */
    public function solved(Delivery $delivery, VendorMember $by): void
    {
        if ($delivery->problem === null || $delivery->stage === 'back') {
            throw new Refusal('There is nothing to solve here.');
        }

        $this->log->add($delivery->vendor_id, $by, 'delivery.solved', ['number' => (string) $delivery->order->number, 'why' => $delivery->problem]);
        $delivery->update(['problem' => null]);
    }

    /** The driver says it was handed over, the centre says no. */
    public function notHere(Order $order, StaffMember $by): void
    {
        $delivery = Delivery::query()->where('order_id', $order->id)->lockForUpdate()->first();

        if ($delivery === null || $delivery->stage !== 'done' || $delivery->proof !== 'wait') {
            throw new Refusal('This order has moved on. Look at it again.');
        }

        $delivery->update(['problem' => 'The centre says that it is not there']);
        $this->talk->step($order, $by, 'not_here', 'says that it is not there');
        $this->talk->newsToVendor($order, News::NotReallyThere);
    }
}
