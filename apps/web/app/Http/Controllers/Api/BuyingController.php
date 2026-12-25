<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Access\Ability;
use App\Buying\BuyDesk;
use App\Buying\BuyReport;
use App\Buying\LateDesk;
use App\Buying\Order;
use App\Buying\OrderDesk;
use App\Buying\OrderReport;
use App\Delivery\Planning;
use App\Delivery\SetupDesk;
use App\Http\Controllers\Centre\BuysThings;
use App\Http\Controllers\Centre\CentreController as InsideCentre;
use App\Http\Requests\BuyRequestForm;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Buying in the care app. Sending back and paying are on the website. */
final class BuyingController extends InsideCentre
{
    use BuysThings;

    public function basket(Request $request, BuyReport $report): JsonResponse
    {
        $this->allow($request, Ability::SeeStore);

        return response()->json(['basket' => $report->basket($this->me($request))]);
    }

    public function put(Request $request, BuyDesk $desk, BuyReport $report): JsonResponse
    {
        $this->putInBasket($request, $desk);

        return $this->basket($request, $report);
    }

    public function ask(BuyRequestForm $request, BuyDesk $desk, BuyReport $report): JsonResponse
    {
        return response()->json(['request' => $report->request($this->askToBuy($request, $desk), $this->me($request))], 201);
    }

    public function show(Request $request, string $centre, string $buy, BuyReport $report): JsonResponse
    {
        return response()->json(['request' => $report->request($this->buy($request, $buy), $this->me($request))]);
    }

    public function yes(Request $request, string $centre, string $buy, BuyDesk $desk, BuyReport $report): JsonResponse
    {
        $this->sayYes($request, $buy, $desk);

        return $this->show($request, $centre, $buy, $report);
    }

    public function no(Request $request, string $centre, string $buy, BuyDesk $desk, BuyReport $report): JsonResponse
    {
        $this->sayNo($request, $buy, $desk);

        return $this->show($request, $centre, $buy, $report);
    }

    public function orders(Request $request, BuyReport $report): JsonResponse
    {
        $this->allow($request, Ability::SeeStore);

        return response()->json($report->page($this->me($request), $request->boolean('all')));
    }

    public function follow(Request $request, string $centre, string $order, OrderReport $report): JsonResponse
    {
        return $this->file($request, $this->order($request, $order), $report);
    }

    public function cancel(Request $request, string $centre, string $order, OrderDesk $desk, OrderReport $report): JsonResponse
    {
        $this->allow($request, Ability::ApproveBuying);
        $desk->cancel($this->order($request, $order), $this->reason($request, 'Type why. The vendor can read it.'), $this->me($request));

        return $this->file($request, $this->order($request, $order), $report);
    }

    public function received(Request $request, string $centre, string $order, OrderDesk $desk, OrderReport $report): JsonResponse
    {
        $desk->receive($this->order($request, $order), $this->me($request));

        return $this->file($request, $this->order($request, $order), $report);
    }

    public function notHere(Request $request, string $centre, string $order, Planning $planning, OrderReport $report): JsonResponse
    {
        $planning->notHere($this->order($request, $order), $this->me($request));

        return $this->file($request, $this->order($request, $order), $report);
    }

    public function sign(Request $request, string $centre, string $order, string $job, SetupDesk $desk, OrderReport $report): JsonResponse
    {
        $desk->sign($this->machine($request, $order, $job), $this->me($request));

        return $this->file($request, $this->order($request, $order), $report);
    }

    /** Answers with the new order. */
    public function takeOffer(Request $request, string $centre, string $order, string $offer, LateDesk $desk, OrderReport $report): JsonResponse
    {
        return $this->file($request, $this->sayYesToOffer($request, $order, $offer, $desk), $report);
    }

    public function refuseOffer(Request $request, string $centre, string $order, string $offer, LateDesk $desk, OrderReport $report): JsonResponse
    {
        $this->sayNoToOffer($request, $order, $offer, $desk);

        return $this->file($request, $this->order($request, $order), $report);
    }

    private function file(Request $request, Order $order, OrderReport $report): JsonResponse
    {
        return response()->json(['order' => $report->file($order, $this->me($request))]);
    }
}
