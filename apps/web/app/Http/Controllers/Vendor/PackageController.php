<?php

declare(strict_types=1);

namespace App\Http\Controllers\Vendor;

use App\Country\Country;
use App\Packages\Invoice;
use App\Packages\PackageReport;
use App\Packages\VendorInvoices;
use App\Shop\FirstOrders;
use App\Updates\Updates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** What a vendor pays to HQ, and how its orders go against our aims. Only admins see money. */
final class PackageController extends VendorController
{
    public function index(Request $request, PackageReport $report, FirstOrders $first): Response
    {
        $this->open($request);
        $vendor = $this->vendor($request);

        return Inertia::render('vendor/Package', [...$this->frame($request), ...$report->ofVendor($vendor), 'aims' => $first->own($vendor)]);
    }

    public function address(Request $request, VendorInvoices $invoices): RedirectResponse
    {
        $this->open($request);
        $address = $request->validate(['address' => ['required', 'string', 'min:5', 'max:300']], ['address.*' => 'Type the address of the company.'])['address'];
        $invoices->address($this->vendor($request), trim($address));

        return to_route('vendor.package')->with('message', $this->done('Saved', 'It stands on the next invoice. Old ones stay as they were.'));
    }

    public function paper(Request $request, string $invoice, PackageReport $report): Response
    {
        $this->open($request);
        $vendor = $this->vendor($request);

        return Inertia::render('InvoicePaper', ['invoice' => $report->invoice(Invoice::query()->where('vendor_id', $vendor->id)->findOrFail($invoice), Country::of($vendor->country)->today()->toDateString()), 'back' => '/vendor/package']);
    }

    /** Who has an invoice can always read it, also when the function goes back. */
    private function open(Request $request): void
    {
        $this->admin($request);
        $vendor = $this->vendor($request);
        abort_unless(app(Updates::class)->has(VendorInvoices::UPDATE, $vendor) || Invoice::query()->where('vendor_id', $vendor->id)->exists(), 404);
    }
}
