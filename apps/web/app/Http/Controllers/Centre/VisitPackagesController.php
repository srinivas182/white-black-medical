<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Diary\Visit;
use App\Patients\Patient;
use App\VisitPackages\PackageDesk;
use App\VisitPackages\PackageOffer;
use App\VisitPackages\PackageReport;
use App\VisitPackages\PackageRules;
use App\VisitPackages\PatientPackage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Visits that patients pay ahead. */
final class VisitPackagesController extends CentreController
{
    public function index(Request $request, PackageReport $report, PackageDesk $desk): Response
    {
        $this->allow($request, Ability::SeeBills);
        abort_unless($desk->known($this->centre($request)), 404);

        return Inertia::render('centre/VisitPackages', [...$this->frame($request), ...$report->page($this->centre($request)), 'maySet' => $this->me($request)->may(Ability::ManagePrices), 'mayEnd' => $this->me($request)->may(Ability::CorrectBills)]);
    }

    public function store(Request $request, PackageDesk $desk, PackageRules $rules): RedirectResponse
    {
        $this->allow($request, Ability::ManagePrices);
        $data = $request->validate(['name' => ['required', 'string', 'max:80'], 'service' => ['required', 'uuid'], 'visits' => ['required', 'integer', "between:{$rules->number('least')},{$rules->number('most')}"]],
            ['name.*' => 'Type a short name.', 'service.*' => 'Choose a service.', 'visits.*' => "Choose {$rules->number('least')} to {$rules->number('most')} visits."]);
        $offer = $desk->offer(trim($data['name']), $data['service'], (int) $data['visits'], $this->centre($request), $this->me($request));

        return to_route('centre.packages')->with('message', $this->done("{$offer->name} can be sold", 'Sell it from the file of a patient. Patients with the app can buy it too.'));
    }

    public function turn(Request $request, string $offer, PackageDesk $desk): RedirectResponse
    {
        $this->allow($request, Ability::ManagePrices);
        $open = (bool) $request->validate(['open' => ['required', 'boolean']])['open'];
        $desk->turn(PackageOffer::query()->findOrFail($offer), $open, $this->centre($request), $this->me($request));

        return to_route('centre.packages')->with('message', $open ? $this->done('It can be sold again', 'At the price of today.') : $this->done('It is not sold any more', 'Who has bought it can still use it.'));
    }

    public function sell(Request $request, string $patient, PackageDesk $desk): RedirectResponse
    {
        $this->allow($request, Ability::MakeBills);
        $data = $request->validate(['offer' => ['required', 'uuid'], 'expected' => ['required', 'integer', 'min:1'], 'key' => ['required', 'uuid'], 'told' => ['accepted'], 'bill_to' => ['nullable', 'string', 'max:300']], ['offer.*' => 'Choose a package.', 'told.*' => 'Read the points to the patient first.']);
        $package = DB::transaction(fn (): PatientPackage => $desk->sell(PackageOffer::query()->with('service')->whereKey($data['offer'])->firstOrFail(), Patient::query()->findOrFail($patient), (int) $data['expected'], trim($data['bill_to'] ?? ''), $data['key'], $this->centre($request), $this->me($request)));

        return to_route('centre.bill', $package->bill_id)->with('message', $this->done('The bill is ready', 'When it is paid, the visits can be used.'));
    }

    public function end(Request $request, string $package, PackageDesk $desk): RedirectResponse
    {
        $this->allow($request, Ability::CorrectBills);
        $why = trim($request->validate(['why' => ['required', 'string', 'max:200']], ['why.*' => 'Say why, in a few words.'])['why']);
        $bill = $desk->end(PatientPackage::query()->findOrFail($package), $why, $this->centre($request), $this->me($request));
        $owed = $bill->load(['payments', 'creditNote'])->open() < 0;

        return to_route('centre.bill', $bill->id)->with('message', $owed ? $this->done('The package has ended', 'Now give the money back. The bill says how much.') : $this->done('The package has ended', 'It was not paid, so nothing has to go back.'));
    }

    public function take(Request $request, string $visit, PackageDesk $desk): RedirectResponse
    {
        $this->taken($request, $visit, $desk);

        return to_route('centre.visit', $visit)->with('message', $this->done('Taken from the package', 'This visit needs no bill.'));
    }

    /** The same for the care app. */
    public function takeInApp(Request $request, string $centre, string $visit, PackageDesk $desk, PackageReport $report): JsonResponse
    {
        $this->taken($request, $visit, $desk);

        return response()->json(['package' => $report->forVisit(Visit::query()->findOrFail($visit))]);
    }

    public function undo(Request $request, string $visit, PackageDesk $desk): RedirectResponse
    {
        $this->allow($request, Ability::CorrectBills);
        $why = trim($request->validate(['why' => ['required', 'string', 'max:200']], ['why.*' => 'Say why, in a few words.'])['why']);
        $desk->undo(Visit::query()->findOrFail($visit), $why, $this->me($request));

        return to_route('centre.visit', $visit)->with('message', $this->done('Put back into the package', 'Now you can make a bill for this visit.'));
    }

    private function taken(Request $request, string $visit, PackageDesk $desk): void
    {
        // Who gives care can do it too: a solo GP has no desk.
        $me = $this->me($request);
        abort_unless($me->may(Ability::MakeBills) || $me->may(Ability::HoldOnline), 403);
        $desk->take(Visit::query()->findOrFail($visit), $me);
    }
}
