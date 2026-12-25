<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Buying\BuyDesk;
use App\Buying\BuyRequest;
use App\Buying\LateDesk;
use App\Buying\Order;
use App\Buying\OrderRules;
use App\Delivery\SetupJob;
use App\Http\Requests\BuyRequestForm;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Buying, the same steps for the website and the care app. */
trait BuysThings
{
    /** The own request, or any request for somebody who answers them. */
    protected function buy(Request $request, string $id): BuyRequest
    {
        $this->allow($request, Ability::SeeStore);
        $found = BuyRequest::query()->findOrFail($id);
        abort_unless($found->asked_by === $this->me($request)->id || $this->me($request)->may(Ability::ApproveBuying), 404);

        return $found;
    }

    /** Only orders of this centre exist here. */
    protected function order(Request $request, string $id): Order
    {
        $this->allow($request, Ability::SeeStore);

        return Order::ofCentre($this->centre($request)->id)->with(['vendor', 'lines', 'returns'])->findOrFail($id);
    }

    protected function putInBasket(Request $request, BuyDesk $desk): void
    {
        $this->allow($request, Ability::SeeStore);
        $data = $request->validate(['product' => ['required', 'uuid'], 'amount' => ['required', 'integer', 'between:0,'.app(OrderRules::class)->number('mostOfOne')]], ['amount.*' => 'Type a number from 1 to 999.']);
        $desk->put($data['product'], (int) $data['amount'], $this->me($request));
    }

    protected function askToBuy(BuyRequestForm $request, BuyDesk $desk): BuyRequest
    {
        $this->allow($request, Ability::SeeStore);

        return $desk->ask($request->why(), $request->delivery(), $this->centre($request), $this->me($request));
    }

    /** @return list<Order> */
    protected function sayYes(Request $request, string $id, BuyDesk $desk): array
    {
        $this->allow($request, Ability::ApproveBuying);
        $data = $request->validate(['total' => ['required', 'integer', 'min:0'], 'ways' => ['present', 'array', 'max:40'], 'ways.*' => ['string', Rule::in(app(OrderRules::class)->ways())], 'amounts' => ['array', 'max:40'], 'amounts.*' => ['integer', 'between:0,'.app(OrderRules::class)->number('mostOfOne')]], ['ways.*' => 'Choose how you pay each vendor.', 'amounts.*' => 'Type a number from 0 to 999.']);

        return $desk->approve($this->buy($request, $id), array_map(intval(...), $data['amounts'] ?? []), $data['ways'], (int) $data['total'], $this->centre($request), $this->me($request));
    }

    protected function sayNo(Request $request, string $id, BuyDesk $desk): void
    {
        $this->allow($request, Ability::ApproveBuying);
        $desk->refuse($this->buy($request, $id), $this->reason($request, 'Type why. The person who asked can read it.'), $this->me($request));
    }

    /** The vendor that HQ found in place of a late one. */
    protected function sayYesToOffer(Request $request, string $order, string $offer, LateDesk $desk): Order
    {
        $this->allow($request, Ability::ApproveBuying);
        $data = $request->validate(['total' => ['required', 'integer', 'min:0'], 'way' => ['required', Rule::in(app(OrderRules::class)->ways())], 'understood' => ['boolean']], ['way.*' => 'Choose how you pay the new vendor.']);
        $found = $this->order($request, $order)->offers()->findOrFail($offer);

        return $desk->take($found, $data['way'], (int) $data['total'], $request->boolean('understood'), $this->centre($request), $this->me($request));
    }

    protected function sayNoToOffer(Request $request, string $order, string $offer, LateDesk $desk): void
    {
        $this->allow($request, Ability::ApproveBuying);
        $desk->refuse($this->order($request, $order)->offers()->findOrFail($offer), $this->reason($request, 'Type why. We look for something better.'), $this->me($request));
    }

    /** Only machines of this order. */
    protected function machine(Request $request, string $order, string $job): SetupJob
    {
        return SetupJob::query()->with('order.vendor')->where('order_id', $this->order($request, $order)->id)->findOrFail($job);
    }

    protected function reason(Request $request, string $words): string
    {
        return trim($request->validate(['reason' => ['required', 'string', 'max:300', 'regex:/\p{L}/u']], ['reason.*' => $words])['reason']);
    }
}
