<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Access\Ability;
use App\Bills\Bill;
use App\Bills\BillMaker;
use App\Bills\BillPost;
use App\Bills\BillReport;
use App\Bills\CashDesk;
use App\Country\Country;
use App\Http\Controllers\Centre\CentreController as InsideCentre;
use App\Http\Requests\BillRequest;
use App\Http\Requests\PaymentRequest;
use App\Online\PayLinks;
use App\Online\Refund;
use App\Online\Refunds;
use App\Patients\Patient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Cancelling a bill and undoing a payment are on the website only. */
final class BillsController extends InsideCentre
{
    public function index(Request $request, BillReport $report): JsonResponse
    {
        $this->allow($request, Ability::SeeBills);

        return response()->json([...$report->overview($this->centre($request), $request->boolean('open')), 'mayApprove' => $this->me($request)->may(Ability::ApproveDiscounts)]);
    }

    public function form(Request $request, string $centre, string $patient, BillReport $report): JsonResponse
    {
        $this->allow($request, Ability::MakeBills);

        return response()->json($report->form(Patient::query()->findOrFail($patient), $this->centre($request), str()->isUuid($request->query('visit')) ? $request->string('visit')->toString() : null));
    }

    public function store(BillRequest $request, string $centre, string $patient, BillMaker $maker): JsonResponse
    {
        $this->allow($request, Ability::MakeBills);
        $made = $maker->make($request->draft($patient), $this->centre($request), $this->me($request));

        return response()->json(['bill' => $made instanceof Bill ? $made->id : null, 'waiting' => ! $made instanceof Bill], 201);
    }

    public function show(Request $request, string $centre, string $bill, BillReport $report): JsonResponse
    {
        $this->allow($request, Ability::SeeBills);

        return response()->json(['bill' => $report->full(Bill::query()->findOrFail($bill)), 'mayReceive' => $this->me($request)->may(Ability::MakeBills)]);
    }

    public function pay(PaymentRequest $request, string $centre, string $bill, CashDesk $desk, BillReport $report): JsonResponse
    {
        $this->allow($request, Ability::MakeBills);
        $found = Bill::query()->findOrFail($bill);
        $desk->receive($found, $request->way(), $request->cents(), $request->string('key')->toString(), Country::of($this->centre($request)->country), $this->me($request));

        return response()->json(['bill' => $report->full($found->refresh()), 'mayReceive' => true], 201);
    }

    public function send(Request $request, string $centre, string $bill, BillPost $post): JsonResponse
    {
        $this->allow($request, Ability::MakeBills);
        $post->send(Bill::query()->findOrFail($bill), Country::of($this->centre($request)->country), $this->me($request));

        return response()->json(['sent' => true], 202);
    }

    public function payLink(Request $request, string $centre, string $bill, PayLinks $links): JsonResponse
    {
        $this->allow($request, Ability::MakeBills);
        $address = $links->make(Bill::query()->findOrFail($bill));

        return response()->json(['address' => $address, 'picture' => PayLinks::picture($address)], 201);
    }

    public function answerRefund(Request $request, string $centre, string $refund, Refunds $refunds): JsonResponse
    {
        $this->allow($request, Ability::GiveMoneyBack);
        $yes = (bool) $request->validate(['yes' => ['required', 'boolean']])['yes'];
        $refunds->answer(Refund::query()->findOrFail($refund), $yes, Country::of($this->centre($request)->country), $this->me($request));

        return response()->json(['answered' => true]);
    }

    public function decide(Request $request, string $centre, string $discount, BillMaker $maker): JsonResponse
    {
        $this->allow($request, Ability::ApproveDiscounts);
        $yes = (bool) $request->validate(['yes' => ['required', 'boolean']])['yes'];

        return response()->json(['bill' => $maker->decide($discount, $yes, $this->centre($request), $this->me($request))?->id]);
    }
}
