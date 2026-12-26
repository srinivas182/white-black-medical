<?php

declare(strict_types=1);

namespace App\Http\Controllers\Hq;

use App\Access\HqAbility;
use App\Country\Country;
use App\Packages\PackageReport;
use App\Packages\PriceBook;
use App\Prices\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** What HQ sells: packages and add-ons, never a part of what a centre earns. */
final class PackagesController extends HqController
{
    public function index(Request $request, PackageReport $report): Response
    {
        $this->allow($request, HqAbility::HandleInvoices);

        return Inertia::render('hq/Packages', [...$this->frame($request), ...$report->shop($this->country()), 'maySell' => $this->me($request)->may(HqAbility::SetPackages)]);
    }

    public function price(Request $request, PriceBook $prices): RedirectResponse
    {
        $this->allow($request, HqAbility::SetPackages);
        $data = $request->validate(['item' => ['required', 'string', 'max:60', 'regex:/^(package|module|vendor):[a-z-]+$/'], 'price' => ['required', 'string', 'max:20'], 'from' => ['required', 'date_format:Y-m-d']], ['price.*' => 'Type the price.', 'from.*' => 'Choose the first day.', 'item.*' => 'Choose what you sell.']);

        try {
            $cents = Money::parse($data['price']);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['price' => $e->getMessage()]);
        }

        $prices->set($data['item'], $cents, $data['from'], $this->country(), $this->me($request));

        return to_route('hq.packages')->with('message', $this->done('The price is saved', 'Invoices use it from that day.'));
    }

    public function modules(Request $request, string $package, PriceBook $prices): RedirectResponse
    {
        $this->allow($request, HqAbility::SetPackages);
        abort_unless(in_array($package, array_column($this->roles->packages(), 'key'), true), 404);
        $data = $request->validate(['modules' => ['present', 'array'], 'modules.*' => ['string', 'max:40']]);
        $prices->setModules($package, array_values(array_unique($data['modules'])), $this->me($request));

        return to_route('hq.packages')->with('message', $this->done('Saved', 'It counts at once for every centre with this package.'));
    }

    private function country(): Country
    {
        return Country::of(config()->string('platform.country'));
    }
}
