<?php

declare(strict_types=1);

namespace App\Buying;

use App\Centres\StaffMember;
use App\Country\Country;
use App\Delivery\AfterArrival;
use App\Delivery\CrewMember;
use App\Refusal;
use App\Safety\NoticeDesk;
use App\Shop\StockBook;
use App\Shop\VendorMember;
use Illuminate\Support\Carbon;

/** The way of an order, step by step. The money goes from the centre to the vendor. We only write down what both say. */
final readonly class OrderDesk
{
    public function __construct(private OrderRules $rules, private OrderTalk $talk, private StockBook $stock, private AfterArrival $after) {}

    // What the vendor does

    public function accept(Order $order, string $deliverBy, ?string $invoice, VendorMember $by): void
    {
        $order = $this->fresh($order, ['sent']);
        $order->update(['stage' => 'accepted', 'accepted_at' => now(), 'deliver_by' => $deliverBy, 'invoice' => $invoice, 'branch_by' => null]);
        $this->stock->take($order, $by->name);
        OrderOffer::endFor($order->id);
        $later = $this->rules->laterThanStore($order, $this->country($order));
        $day = Carbon::parse($deliverBy)->format('j M Y');
        $this->talk->step($order, $by, 'accepted', "said yes. It arrives until {$day}", ['day' => $day]);
        $this->talk->newsToCentre($order, $later ? News::ComesLater : News::VendorSaidYes);
    }

    public function refuse(Order $order, string $reason, VendorMember $by): void
    {
        $order = $this->fresh($order, ['sent']);
        $order->update(['stage' => 'refused', 'reason' => $reason, 'ended_at' => now(), 'branch_by' => null]);
        OrderOffer::endFor($order->id);
        $this->talk->step($order, $by, 'refused', "said no: {$reason}", ['why' => $reason]);
        $this->talk->newsToCentre($order, News::VendorSaidNo);
    }

    /**
     * @param  array<string, string>  $batches  Per line
     * @param  bool  $tell  Not when the centre gets another message at the same moment
     */
    public function send(Order $order, ?string $carrier, array $batches, VendorMember|CrewMember $by, bool $tell = true): void
    {
        $order = $this->fresh($order, ['accepted']);

        if ($order->pay_way === 'first' && $order->pay_state !== 'paid') {
            throw new Refusal('You asked for payment first. Say that the money is there, then send.');
        }

        $by instanceof VendorMember && AfterArrival::byHand($order);
        $batches = [...$batches, ...$this->stock->batches($order, $by->name)];

        foreach ($order->lines as $line) {
            if (NoticeDesk::calledBack($line->product_id, ($batches[$line->id] ?? '') ?: null)) {
                throw new Refusal("{$line->name} of this batch was called back. You cannot send it.");
            }

            $line->update(['batch' => ($batches[$line->id] ?? '') ?: null]);
        }

        $order->update(['stage' => 'on_way', 'sent_at' => now(), 'carrier' => $carrier]);
        $this->talk->step($order, $by, 'on_way', 'sent it'.($carrier === null ? '' : " with {$carrier}"));
        $tell && $this->talk->newsToCentre($order, News::OnTheWay);
    }

    /** The vendor cannot keep a yes that it gave. */
    public function stop(Order $order, string $reason, VendorMember $by): void
    {
        $order = $this->fresh($order, ['accepted', 'on_way']);
        $this->end($order, $reason, $by->name);
        $this->talk->step($order, $by, 'stopped', "cancelled the order: {$reason}", ['why' => $reason]);
        $this->talk->newsToCentre($order, News::VendorCancelled);
    }

    public function money(Order $order, bool $there, VendorMember|CrewMember $by): void
    {
        $order = $this->fresh($order, ['accepted', 'on_way', 'received']);

        if ($order->pay_state === 'paid') {
            throw new Refusal('This order is paid already.');
        }

        if (! $there && $order->pay_state !== 'said') {
            throw new Refusal('The centre has not said that it paid.');
        }

        $order->update(['pay_state' => $there ? 'paid' : 'open']);
        $this->talk->step($order, $by, $there ? 'paid' : 'not_paid', $there ? 'has the money' : 'did not find the money');
        $there || $this->talk->newsToCentre($order, News::NoPaymentFound);
    }

    /** The driver has the code of the centre: it is there. */
    public function arrived(Order $order, CrewMember $by): void
    {
        $order = Order::query()->with(['vendor', 'lines', 'branch'])->lockForUpdate()->findOrFail($order->id);

        // Somebody of the centre was faster with "It is here", while the phone of the driver had no internet.
        if ($order->stage === 'on_way') {
            $order->update(['stage' => 'received', 'received_at' => now()]);
            $this->talk->step($order, $by, 'handed_over', 'handed it over. The centre said the code');
        }

        $this->after->run($order);
    }

    // What the centre does

    public function cancel(Order $order, string $reason, StaffMember $by): void
    {
        $order = $this->fresh($order, Order::RUNNING);

        if ($this->rules->freeToCancel($order, $this->country($order)) === null) {
            throw new Refusal('The vendor said yes and is in time. Call them if you want to stop it.');
        }

        $this->end($order, $reason, $order->centre_name);
        $this->talk->step($order, $by, 'cancelled', "cancelled the order: {$reason}", ['why' => $reason]);
        $this->talk->newsToVendor($order, News::CentreCancelled);
    }

    /** The centre chose the vendor that HQ found. The caller has looked that the order is late. */
    public function endForOther(Order $order, StaffMember $by): void
    {
        $order = $this->fresh($order, ['sent', 'accepted']);
        $why = 'It was late, another vendor delivers';
        $this->end($order, $why, $order->centre_name);
        $this->talk->step($order, $by, 'cancelled', 'cancelled the order. Another vendor delivers', ['why' => $why]);
        $this->talk->newsToVendor($order, News::CentreCancelled);
    }

    public function sayPaid(Order $order, StaffMember $by): void
    {
        $order = $this->fresh($order, ['accepted', 'on_way', 'received']);

        if ($order->pay_state !== 'open') {
            throw new Refusal('Somebody wrote down the payment already.');
        }

        $order->update(['pay_state' => 'said']);
        $this->talk->step($order, $by, 'said_paid', 'paid');
        $this->talk->newsToVendor($order, News::CentrePaid);
    }

    public function receive(Order $order, StaffMember $by): void
    {
        // Some vendors forget to say that it is on the way.
        $order = $this->fresh($order, ['accepted', 'on_way']);
        $order->update(['stage' => 'received', 'received_at' => now()]);
        $this->talk->step($order, $by, 'received', 'received it');
        $this->after->run($order);
    }

    /** What is still to pay: goods that go back come off, when nothing was paid yet. */
    public static function toPay(Order $order): int
    {
        return $order->pay_state === 'paid' || in_array($order->stage, Order::ENDED, true) ? 0
            : max(0, $order->total_cents - (int) $order->returns->filter(fn (OrderReturn $r): bool => $r->off && in_array($r->stage, ['agreed', 'settled', 'closed'], true))->sum('amount_cents'));
    }

    /** Paid already? Then the vendor owes the money, and we keep that open until the centre has it. */
    private function end(Order $order, string $reason, string $actor): void
    {
        // What is on the road comes back later. A person counts it then.
        $order->stage === 'accepted' && $this->stock->putBack($order, $actor);
        OrderOffer::endFor($order->id);

        if ($order->pay_state !== 'open') {
            OrderReturn::create([
                'order_id' => $order->id, 'reason' => 'cancelled', 'wants' => 'money', 'stage' => 'agreed', 'amount_cents' => $order->total_cents, 'due_at' => $this->rules->workdayEnd($this->rules->number('refereeAfter'), $this->country($order)),
                'lines' => $order->lines->map(fn (OrderLine $l): array => ['line' => $l->id, 'name' => $l->name, 'amount' => $l->amount])->all(),
            ]);
        }

        $order->update(['stage' => 'cancelled', 'reason' => $reason, 'ended_at' => now(), 'branch_by' => null]);
    }

    /** @param  list<string>  $stages */
    private function fresh(Order $order, array $stages): Order
    {
        $order = Order::query()->with(['vendor', 'lines', 'branch'])->lockForUpdate()->findOrFail($order->id);

        return in_array($order->stage, $stages, true) ? $order : throw new Refusal('This order has moved on. Look at it again.');
    }

    private function country(Order $order): Country
    {
        return Country::of($order->vendor->country);
    }
}
