<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Buying\BuyDesk;
use App\Buying\BuyReport;
use App\Http\Requests\BuyRequestForm;
use App\Prices\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** The basket, asking, and the yes or no. */
final class BuyingController extends CentreController
{
    use BuysThings;

    public function basket(Request $request, BuyReport $report): Response
    {
        $this->allow($request, Ability::SeeStore);

        return Inertia::render('centre/Basket', [...$this->frame($request), 'basket' => $report->basket($this->me($request))]);
    }

    public function put(Request $request, BuyDesk $desk): RedirectResponse
    {
        $this->putInBasket($request, $desk);

        return back()->with('message', $request->boolean('quiet') ? null : $this->done('It is in your basket', 'Go on looking, or open the basket.'));
    }

    public function ask(BuyRequestForm $request, BuyDesk $desk, BuyReport $report): RedirectResponse
    {
        $made = $this->askToBuy($request, $desk);

        return to_route('centre.buy', $made->id)->with('message', $report->request($made, $this->me($request))['mayAnswer'] ? null : $this->done('You have asked', 'You see the answer here and get a message about each order.'));
    }

    public function show(Request $request, string $buy, BuyReport $report): Response
    {
        return Inertia::render('centre/Buy', [...$this->frame($request), 'request' => $report->request($this->buy($request, $buy), $this->me($request))]);
    }

    public function yes(Request $request, string $buy, BuyDesk $desk): RedirectResponse
    {
        $orders = $this->sayYes($request, $buy, $desk);

        return to_route('centre.buy', $buy)->with('message', $this->done(count($orders) === 1 ? 'The order is out' : count($orders).' orders are out', 'Each vendor has to say yes now. Until then you can cancel free.'));
    }

    public function no(Request $request, string $buy, BuyDesk $desk): RedirectResponse
    {
        $this->sayNo($request, $buy, $desk);

        return to_route('centre.buy', $buy)->with('message', $this->done('You said no', 'The person who asked can read why.'));
    }

    public function withdraw(Request $request, string $buy, BuyDesk $desk): RedirectResponse
    {
        $desk->withdraw($this->buy($request, $buy), $this->me($request));

        return to_route('centre.orders')->with('message', $this->done('Taken back', 'Nothing is ordered.'));
    }

    public function limit(Request $request, BuyDesk $desk): RedirectResponse
    {
        $this->allow($request, Ability::SetBuyLimit);

        try {
            $cents = Money::parse($request->string('limit')->toString());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['limit' => $e->getMessage()]);
        }

        $desk->setLimit($cents, $this->me($request));

        return back()->with('message', $this->done('Saved', $cents === 0 ? 'You say yes to everything yourself.' : 'Up to '.Money::text($cents).' your practice manager can buy without you.'));
    }
}
