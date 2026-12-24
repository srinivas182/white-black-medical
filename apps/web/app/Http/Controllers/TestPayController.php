<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Connections\Services\TestPayments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Plays the page of a payment service on test systems. It asks for no card number. */
final class TestPayController extends Controller
{
    public function show(string $reference, TestPayments $payments): Response
    {
        return Inertia::render('TestPay', ['reference' => $reference, 'cents' => ($payments->find($reference) ?? abort(404))['cents']]);
    }

    public function finish(Request $request, string $reference, TestPayments $payments): RedirectResponse
    {
        return redirect($payments->finish($reference, (bool) $request->validate(['paid' => ['required', 'boolean']])['paid']));
    }
}
