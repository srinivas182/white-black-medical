<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Buying\BuyReport;
use App\Buying\LateDesk;
use App\Buying\OrderDesk;
use App\Buying\OrderReport;
use App\Buying\OrderReturn;
use App\Buying\OrderRules;
use App\Buying\ReturnDesk;
use App\Buying\Returns;
use App\Delivery\Delivery;
use App\Delivery\DeliveryReport;
use App\Delivery\Planning;
use App\Delivery\Proofs;
use App\Delivery\SetupDesk;
use App\Http\Controllers\Vendor\DeliveriesController;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as File;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Orders of the centre: follow, pay, receive, send back. */
final class OrdersController extends CentreController
{
    use BuysThings;

    public function index(Request $request, BuyReport $report): Response
    {
        $this->allow($request, Ability::SeeStore);

        return Inertia::render('centre/Orders', [...$this->frame($request), ...$report->page($this->me($request), $request->boolean('all'))]);
    }

    public function show(Request $request, string $order, OrderReport $report): Response
    {
        return Inertia::render('centre/Order', [...$this->frame($request), 'order' => $report->file($this->order($request, $order), $this->me($request))]);
    }

    public function cancel(Request $request, string $order, OrderDesk $desk): RedirectResponse
    {
        $this->allow($request, Ability::ApproveBuying);
        $desk->cancel($this->order($request, $order), $this->reason($request, 'Type why. The vendor can read it.'), $this->me($request));

        return $this->to($order, 'Cancelled', 'The vendor gets a message. If you paid already, the vendor has to give it back.');
    }

    public function paid(Request $request, string $order, OrderDesk $desk): RedirectResponse
    {
        $this->allow($request, Ability::PayOrders);
        $desk->sayPaid($this->order($request, $order), $this->me($request));

        return $this->to($order, 'Written down', 'The vendor looks at its bank and says when the money is there.');
    }

    public function received(Request $request, string $order, OrderDesk $desk): RedirectResponse
    {
        $desk->receive($this->order($request, $order), $this->me($request));

        return $this->to($order, 'It arrived', 'Open it today. If something is broken or missing, say it here.');
    }

    /** The driver says that it was handed over, but it is not there. */
    public function notHere(Request $request, string $order, Planning $planning): RedirectResponse
    {
        $planning->notHere($this->order($request, $order), $this->me($request));

        return $this->to($order, 'The vendor knows it now', 'We told them that it is not there. They have to call you.');
    }

    public function proof(Request $request, string $order, Proofs $proofs): File
    {
        return DeliveriesController::picture($proofs->read(Delivery::query()->where('order_id', $this->order($request, $order)->id)->firstOrFail()));
    }

    public function certificate(Request $request, string $order, string $job, DeliveryReport $report): Response
    {
        return Inertia::render('Certificate', ['c' => $report->certificate($this->machine($request, $order, $job)), 'side' => 'centre']);
    }

    /** The state in which the goods left the centre. */
    public function goodsPhoto(Request $request, string $order, string $return, Proofs $proofs): File
    {
        $back = $this->order($request, $order)->returns()->where('taken_photo', true)->findOrFail($return);

        return DeliveriesController::picture($proofs->readAt(ReturnDesk::photo($back)));
    }

    public function machinePhoto(Request $request, string $order, string $job, Proofs $proofs): File
    {
        return DeliveriesController::picture($proofs->read($this->machine($request, $order, $job)));
    }

    public function sign(Request $request, string $order, string $job, SetupDesk $desk): RedirectResponse
    {
        $desk->sign($this->machine($request, $order, $job), $this->me($request));

        return $this->to($order, 'Signed', 'The certificate is complete. Print it, or open it here at any time.');
    }

    public function takeOffer(Request $request, string $order, string $offer, LateDesk $desk): RedirectResponse
    {
        $new = $this->sayYesToOffer($request, $order, $offer, $desk);

        return $this->to($new->id, 'The new order is out', 'The late one is cancelled. If you paid it already, that vendor has to give the money back.');
    }

    public function refuseOffer(Request $request, string $order, string $offer, LateDesk $desk): RedirectResponse
    {
        $this->sayNoToOffer($request, $order, $offer, $desk);

        return $this->to($order, 'You stay with this vendor', 'We read why. You can still cancel free while it is late.');
    }

    public function back(Request $request, string $order, Returns $returns, OrderRules $rules): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', Rule::in($rules->reasons())], 'words' => ['nullable', 'required_unless:reason,unopened', 'string', 'max:500'], 'wants' => ['required', Rule::in(['money', 'new'])], 'amounts' => ['required', 'array', 'max:40'], 'amounts.*' => ['nullable', 'integer', 'between:0,999'],
        ], ['reason.*' => 'Choose what is wrong.', 'words.*' => 'Say in a few words what you see.', 'wants.*' => 'Choose what you want.', 'amounts.*' => 'Type how many.']);
        $returns->ask($this->order($request, $order), $data['reason'], trim($data['words'] ?? ''), $data['wants'], array_map(intval(...), $data['amounts']), $this->me($request));

        return $this->to($order, 'The vendor knows it now', 'It has 3 working days to answer. After that you can ask us to decide.');
    }

    public function returnStep(Request $request, string $order, string $return, string $step, Returns $returns): RedirectResponse
    {
        $found = $this->order($request, $order)->returns()->findOrFail($return);
        $me = $this->me($request);

        return match ($step) {
            'solved' => tap($this->to($order, 'Solved', 'Good. Nothing is open here any more.'), fn () => $returns->close($found, $me)),
            'keep' => tap($this->to($order, 'You keep it', 'The vendor sees it.'), fn () => $returns->withdraw($found, $me)),
            default => $this->askHq($request, $order, $found, $returns),
        };
    }

    private function askHq(Request $request, string $order, OrderReturn $found, Returns $returns): RedirectResponse
    {
        $returns->toReferee($found, $this->reason($request, 'Tell us in a few words what happened.'), $this->me($request));

        return $this->to($order, 'We look at it', 'HQ reads both sides and decides. You get a message.');
    }

    private function to(string $order, string $title, string $text): RedirectResponse
    {
        return to_route('centre.order', $order)->with('message', $this->done($title, $text));
    }
}
