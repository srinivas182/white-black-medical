<?php

declare(strict_types=1);

namespace App\Http\Controllers\Vendor;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnterVendor;
use App\Http\Requests\VendorRequest;
use App\Shop\Vendors;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** A company that wants to sell. The phone number is proven by the sign-in before. */
final class SellController extends Controller
{
    public function show(Request $request): Response
    {
        return Inertia::render('Sell', ['phone' => $this->account($request)->phone]);
    }

    public function store(VendorRequest $request, Vendors $vendors): RedirectResponse
    {
        $vendor = $vendors->register($this->account($request), $request->string('person')->squish()->toString(), $request->country()->code, $request->company());
        EnterVendor::choose($request, $vendor->id);

        return to_route('vendor.home')->with('message', $this->done('We have your request', 'You can add licences and products now. Centres see them after our yes.'));
    }
}
