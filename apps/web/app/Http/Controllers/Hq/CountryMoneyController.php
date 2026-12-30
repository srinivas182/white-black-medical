<?php

declare(strict_types=1);

namespace App\Http\Controllers\Hq;

use App\Access\HqAbility;
use App\Country\Country;
use App\Country\CountryKit;
use App\Country\TaxRates;
use App\LocalMoney\FirstVendor;
use App\LocalMoney\WayBook;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Money of a country: tax, ways to pay, and the first vendor. */
final class CountryMoneyController extends HqController
{
    public function index(Request $request, string $land, WayBook $book): Response
    {
        $this->open($request);

        return Inertia::render('hq/CountryMoney', [...$this->frame($request), 'page' => $book->page($land, $this->me($request))]);
    }

    public function tax(Request $request, string $land, TaxRates $tax): RedirectResponse
    {
        $this->open($request);
        $request->merge(['rate' => str_replace(',', '.', $request->string('rate')->trim()->toString())]);
        $said = $request->validate(['from' => ['required', 'date_format:Y-m-d'], 'rate' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:50'], 'source' => ['required', 'string', 'min:3', 'max:300']], ['from.*' => 'Choose the first day.', 'rate.*' => 'Type a percentage from 0 to 50.', 'source.*' => 'Write where it stands: a law, a page or a letter.']);
        $tax->add($land, $said['from'], (int) round((float) $said['rate'] * 100), trim($said['source']), $this->me($request));

        return $this->to($land, 'Written down', 'It counts when a second person has looked at the source, before its day.');
    }

    public function taxStep(Request $request, string $land, string $taxchange, string $step, TaxRates $tax): RedirectResponse
    {
        $this->open($request);
        $step === 'check' ? $tax->check($land, $taxchange, $this->me($request)) : $tax->off($land, $taxchange, $this->me($request));

        return $step === 'check' ? $this->to($land, 'Checked', 'Bills use it from its day on. Centres see it now, with what it does to their prices.') : $this->to($land, 'Taken out', 'The tax stays as it was.');
    }

    public function way(Request $request, string $land, WayBook $book): RedirectResponse
    {
        $this->open($request);
        $said = $request->validate(['title' => ['required', 'string', 'min:2', 'max:60'], 'number_name' => ['required', 'string', 'min:3', 'max:60'], 'number_hint' => ['required', 'string', 'min:2', 'max:60'], 'code_name' => ['required', 'string', 'min:3', 'max:60'], 'source' => ['required', 'string', 'min:3', 'max:300']],
            ['title.*' => 'Write the name, as people say it there.', 'number_name.*' => 'Write what people call the number of a shop.', 'number_hint.*' => 'Write an example.', 'code_name.*' => 'Write what people call the code of a payment.', 'source.*' => 'Write where it stands: a page or a letter of the service.']);
        $plain = fn (string $key): string => str($said[$key])->squish()->toString();
        $book->add($land, ['title' => $plain('title'), 'number_name' => $plain('number_name'), 'number_hint' => $plain('number_hint'), 'code_name' => $plain('code_name'), 'source' => $plain('source')], $this->me($request));

        return $this->to($land, 'Written down', 'No centre sees it yet. Somebody who pays like this has to read it.');
    }

    public function wayCheck(Request $request, string $land, string $countryway, WayBook $book): RedirectResponse
    {
        $this->open($request);
        $said = $request->validate(['expert' => ['required', 'string', 'min:5', 'max:120'], 'is' => ['required', 'string', 'min:3', 'max:120'], 'on' => ['required', 'date_format:Y-m-d', 'after:2020-01-01', 'before_or_equal:'.Country::here()->today()->toDateString()]], ['expert.*' => 'Write the full name of the person who has read it.', 'is.*' => 'Write what this person does there.', 'on.*' => 'Choose the day. It cannot be in the future.']);
        $book->check($land, $countryway, trim($said['expert']), trim($said['is']), $said['on'], $this->me($request));

        return $this->to($land, 'Centres can use it now', 'Each centre types its own number. The money goes straight there.');
    }

    public function wayOff(Request $request, string $land, string $countryway, WayBook $book): RedirectResponse
    {
        $this->open($request);
        $book->off($land, $countryway, $this->me($request));

        return $this->to($land, 'It is not offered any more', 'It is gone from all bills. Payments that are written down stay.');
    }

    public function vendor(Request $request, string $land, FirstVendor $first): RedirectResponse
    {
        $this->open($request);
        $vendor = $request->validate(['vendor' => ['nullable', 'uuid']], ['vendor.*' => 'Choose a vendor.'])['vendor'] ?? null;
        $first->choose($land, $vendor, $this->me($request));

        return $vendor === null ? $this->to($land, 'No first vendor now', 'The shop itself stays as it is.') : $this->to($land, 'The first vendor is chosen', 'This opens nothing. The list shows what is still missing.');
    }

    public function vendorSay(Request $request, string $land, string $item, FirstVendor $first): RedirectResponse
    {
        $this->open($request);
        $said = $request->validate(['words' => ['required', 'string', 'min:3', 'max:500'], 'person' => ['required', 'string', 'min:3', 'max:120'], 'on' => ['required', 'date_format:Y-m-d', 'after:2020-01-01', 'before_or_equal:'.Country::here()->today()->toDateString()]], ['words.*' => 'Write the answer.', 'person.*' => 'Write who has said it.', 'on.*' => 'Choose the day. It cannot be in the future.']);
        $first->say($land, $item, trim($said['words']), trim($said['person']), $said['on'], $this->me($request));

        return $this->to($land, 'Written down', 'The answer before it stays in the history.');
    }

    private function open(Request $request): void
    {
        $this->allow($request, HqAbility::KeepCountries);
        abort_unless(app(CountryKit::class)->on(), 404);
    }

    private function to(string $land, string $title, string $text): RedirectResponse
    {
        return to_route('hq.country.money', $land)->with('message', $this->done($title, $text));
    }
}
