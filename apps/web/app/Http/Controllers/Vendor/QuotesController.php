<?php

declare(strict_types=1);

namespace App\Http\Controllers\Vendor;

use App\Country\Country;
use App\Machines\MachineRules;
use App\Prices\Money;
use App\Quotes\Quote;
use App\Quotes\QuoteDesk;
use App\Quotes\QuoteReport;
use App\Service\ServiceDesk;
use App\Shop\VendorMember;
use App\Updates\Updates;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** Prices for one centre. A sales agent sees own ones and those that nobody has taken. */
final class QuotesController extends VendorController
{
    public function index(Request $request, QuoteReport $report): Response
    {
        $this->open($request);

        return Inertia::render('vendor/Quotes', [...$this->frame($request), ...$report->vendor($this->me($request))]);
    }

    public function show(Request $request, QuoteReport $report, MachineRules $rules): Response
    {
        $this->open($request);
        $today = now(Country::zone());

        return Inertia::render('vendor/Quote', [...$this->frame($request), 'quote' => $report->one($this->quote($request), $this->me($request)), 'until' => $today->copy()->addDays($rules->number('quoteDays'))->toDateString()]);
    }

    public function answer(Request $request, QuoteDesk $desk, MachineRules $rules): RedirectResponse
    {
        $today = now(Country::zone());
        $data = $request->validate([
            'lines' => ['required', 'array', 'min:1', "max:{$rules->number('mostLines')}"], 'lines.*.product' => ['required', 'uuid', 'distinct'], 'lines.*.amount' => ['required', 'integer', 'between:1,999'], 'lines.*.price' => ['required', 'string', 'max:20'],
            'days' => ['required', 'integer', 'between:0,365'], 'until' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$today->toDateString(), 'before:'.$today->copy()->addMonths(6)->toDateString()], 'words' => ['nullable', 'string', 'max:500'],
        ], ['lines.*.product.distinct' => 'This product stands there twice. Change the number instead.', 'lines.*.amount.*' => 'Type a number from 1 to 999.', 'lines.*.price.*' => 'Type the price of one.', 'lines.*' => 'Choose a product.', 'lines' => 'Choose at least one product.', 'days.*' => 'Type how many days it takes, 0 to 365.', 'until.*' => 'Choose the last day of this price, within half a year.', 'words.*' => 'Use at most 500 letters.']);
        $lines = [];

        foreach (array_values($data['lines']) as $i => $l) {
            try {
                $lines[] = ['product' => $l['product'], 'amount' => (int) $l['amount'], 'price' => Money::parse($l['price'])];
            } catch (InvalidArgumentException $e) {
                throw ValidationException::withMessages(["lines.{$i}.price" => $e->getMessage()]);
            }
        }

        $stage = '';
        $this->step($request, function (Quote $q, VendorMember $me) use ($desk, $lines, $data, &$stage): void {
            $stage = $desk->answer($q, $lines, (int) $data['days'], $data['until'], trim($data['words'] ?? ''), $me)->stage;
        });

        return to_route('vendor.quotes.show', $this->named($request, 'quote'))->with('message', $stage === 'check' ? $this->done('Head office looks at it', 'You give more off than you may alone. The centre sees it after a yes.') : $this->done('The price is out', 'The centre gets a message.'));
    }

    public function release(Request $request, QuoteDesk $desk): RedirectResponse
    {
        $version = (int) $request->validate(['version' => ['required', 'integer']])['version'];
        $this->step($request, fn (Quote $q, VendorMember $me) => $desk->release($q, $version, $me));

        return back()->with('message', $this->done('The price is out', 'The centre gets a message.'));
    }

    public function decline(Request $request, QuoteDesk $desk): RedirectResponse
    {
        $reason = trim($request->validate(['reason' => ['required', 'string', 'max:300', 'regex:/\p{L}/u']], ['reason.*' => 'Type why. The centre can read it.'])['reason']);
        $this->step($request, fn (Quote $q, VendorMember $me) => $desk->decline($q, $reason, $me));

        return back()->with('message', $this->done('You said no', 'The centre reads why.'));
    }

    public function give(Request $request, QuoteDesk $desk): RedirectResponse
    {
        $to = $this->vendor($request)->members()->findOrFail((string) $request->validate(['to' => ['required', 'uuid']], ['to.*' => 'Choose somebody.'])['to']);
        $this->step($request, fn (Quote $q, VendorMember $me) => $desk->give($q, $to, $me));

        return back()->with('message', $this->done("{$to->name} has it now", 'They get a message.'));
    }

    public function discount(Request $request): RedirectResponse
    {
        $this->admin($request);
        $this->vendor($request)->update(['sales_discount' => (int) $request->validate(['percent' => ['required', 'integer', 'between:0,90']], ['percent.*' => 'Type a number from 0 to 90.'])['percent']]);

        return back()->with('message', $this->done('Saved', 'More than this needs a yes of head office.'));
    }

    private function quote(Request $request): Quote
    {
        $quote = Quote::query()->with(['vendor', 'lines', 'owner'])->where('vendor_id', $this->vendor($request)->id)->findOrFail($this->named($request, 'quote'));
        app(QuoteDesk::class)->mayWork($quote, $this->me($request));

        return $quote;
    }

    /** @param  Closure(Quote, VendorMember): mixed  $work */
    private function step(Request $request, Closure $work): void
    {
        $this->open($request);
        DB::transaction(fn () => $work($this->quote($request), $this->me($request)));
    }

    private function open(Request $request): void
    {
        $this->head($request);
        abort_unless(app(Updates::class)->has(ServiceDesk::UPDATE, $this->vendor($request)), 404);
    }
}
