<?php

declare(strict_types=1);

namespace App\Http\Controllers\Hq;

use App\Access\HqAbility;
use App\Country\Country;
use App\Packages\PackageReport;
use App\Packages\PackageWords;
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
    public function index(Request $request, PackageReport $report, PackageWords $words): Response
    {
        $this->allow($request, HqAbility::HandleInvoices);

        return Inertia::render('hq/Packages', [...$this->frame($request), ...$report->shop($this->country()), 'maySell' => $this->me($request)->may(HqAbility::SetPackages),
            'words' => array_map($words->of(...), array_column($this->roles->packages(), 'key', 'key'))]);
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

    /** What customers read: on the website, and where somebody joins. */
    public function words(Request $request, string $package, PackageWords $words): RedirectResponse
    {
        $this->allow($request, HqAbility::SetPackages);
        abort_unless(in_array($package, array_column($this->roles->packages(), 'key'), true), 404);
        $data = $request->validate(['for' => ['required', 'string', 'max:120'], 'gets' => ['required', 'string', 'max:900']], ['for.*' => 'Say for whom it is, up to 120 letters.', 'gets.*' => 'Write one thing on each line.']);
        $words->set($package, $data['for'], array_map(fn (string $line): string => mb_substr($line, 0, 90), explode("\n", str_replace("\r", '', $data['gets']))), $this->me($request));

        return to_route('hq.packages')->with('message', $this->done('The list is saved', 'The website shows it now.'));
    }

    public function standardWords(Request $request, string $package, PackageWords $words): RedirectResponse
    {
        $this->allow($request, HqAbility::SetPackages);
        $words->standard($package, $this->me($request));

        return to_route('hq.packages')->with('message', $this->done('The standard list is back', 'The website shows it now.'));
    }

    private function country(): Country
    {
        return Country::of(config()->string('platform.country'));
    }
}
