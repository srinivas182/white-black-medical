<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Country\Country;
use App\Packages\Invoice;
use App\Packages\PackageReport;
use App\Packages\Subscription;
use App\Partners\PartnerPages;
use App\Partners\Partners;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** The package of the centre. The owner buys, the practice manager can ask. */
final class PackageController extends CentreController
{
    public function index(Request $request, PackageReport $report): Response
    {
        $this->allow($request, Ability::AskForPackage);
        $me = $this->me($request);

        return Inertia::render('centre/Package', [...$this->frame($request), ...$report->ofCentre($this->centre($request), $me), 'mayBuy' => $me->may(Ability::BuyPackage), 'partner' => app(PartnerPages::class)->ofCentre($this->centre($request))]);
    }

    /** The company that told this centre about us: may it see how far the set-up is? */
    public function share(Request $request, Partners $partners): RedirectResponse
    {
        $this->allow($request, Ability::BuyPackage);
        $yes = (bool) $request->validate(['yes' => ['required', 'boolean']], ['yes.*' => 'Say yes or no.'])['yes'];
        $partners->share($this->centre($request), $yes, $this->me($request));

        return to_route('centre.package')->with('message', $yes ? $this->done('They see how far you are', 'Only the steps of your set-up. You can close it at any time.') : $this->done('It is closed', 'They see only your name.'));
    }

    public function buy(Request $request, string $module, Subscription $subscription): RedirectResponse
    {
        $this->allow($request, Ability::BuyPackage);
        $subscription->buy($module, $this->centre($request), $this->me($request));

        return to_route('centre.package')->with('message', $this->done('It is open now', 'The rest of this month is free. You pay from the next month.'));
    }

    public function stop(Request $request, string $module, Subscription $subscription): RedirectResponse
    {
        $this->allow($request, Ability::BuyPackage);
        $last = $subscription->stop($module, $this->centre($request), $this->me($request));

        return to_route('centre.package')->with('message', $this->done('The add-on ends', "You can use it until {$last->format('j M Y')}. What you wrote in it is kept."));
    }

    public function wish(Request $request, string $module, Subscription $subscription): RedirectResponse
    {
        $this->allow($request, Ability::AskForPackage);
        $subscription->wish($module, $this->me($request));

        return to_route('centre.package')->with('message', $this->done('The owner sees your wish', 'It stands on this page.'));
    }

    /** What stands on the invoices that this centre gets. */
    public function details(Request $request, ActivityLog $log): RedirectResponse
    {
        $this->allow($request, Ability::BuyPackage);
        $country = Country::of($this->centre($request)->country);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'], 'address' => ['nullable', 'string', 'max:300'], 'vat' => ['nullable', 'string', 'regex:/'.$country->vatNumber.'/'],
        ], ['name.*' => 'Type the name for the invoice.', 'address.*' => 'Keep the address under 300 letters.', 'vat.*' => $country->vatNumberHint]);
        DB::table('centre_accounts')->upsert(['for_centre_id' => $this->centre($request)->id, 'name' => $data['name'], 'address' => $data['address'] ?? null, 'vat_number' => $data['vat'] ?? null, 'created_at' => now(), 'updated_at' => now()], ['for_centre_id'], ['name', 'address', 'vat_number', 'updated_at']);
        $log->centre($this->me($request), 'package.account');

        return to_route('centre.package')->with('message', $this->done('Saved', 'New invoices use it.'));
    }

    public function paper(Request $request, string $invoice, PackageReport $report): Response
    {
        $this->allow($request, Ability::AskForPackage);
        $centre = $this->centre($request);
        $found = Invoice::query()->where('for_centre_id', $centre->id)->findOrFail($invoice);

        return Inertia::render('InvoicePaper', ['invoice' => $report->invoice($found, Country::of($centre->country)->today()->toDateString()), 'back' => '/centre/package']);
    }
}
