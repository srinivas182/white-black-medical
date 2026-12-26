<?php

declare(strict_types=1);

namespace App\Http\Controllers\Hq;

use App\Access\HqAbility;
use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Country\Country;
use App\Files\Table;
use App\Packages\HqMoney;
use App\Packages\Invoice;
use App\Packages\InvoicePayment;
use App\Packages\Invoices;
use App\Packages\Overdue;
use App\Packages\PackageReport;
use App\Packages\Subscription;
use App\Packages\VendorInvoices;
use App\Prices\Money;
use App\Refusal;
use App\Shop\Vendor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as File;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** Invoices of HQ to centres. The services come per call, because they can hold the centre of one request. */
final class InvoicesController extends HqController
{
    public function index(Request $request, PackageReport $report, HqMoney $money): Response
    {
        $this->allow($request, HqAbility::HandleInvoices);
        $open = $request->boolean('open');

        return Inertia::render('hq/Invoices', [...$this->frame($request), ...$report->invoices($this->country(), $open), 'onlyOpen' => $open, 'mayCheck' => $money->on()]);
    }

    public function make(Request $request, Invoices $invoices, VendorInvoices $shops): RedirectResponse
    {
        $this->allow($request, HqAbility::HandleInvoices);
        $made = 0;
        $words = null;

        foreach (Centre::query()->where(['status' => 'active', 'cell' => config()->string('platform.cell')])->lazyById(200) as $centre) {
            try {
                $invoices->make($centre) === null ?: $made++;
            } catch (Refusal $refusal) {
                $words = $refusal->getMessage();
            }
        }

        foreach (Vendor::query()->where('stage', 'active')->lazyById(200) as $vendor) {
            try {
                $shops->make($vendor) === null ?: $made++;
            } catch (Refusal $refusal) {
                $words = $refusal->getMessage();
            }
        }

        return to_route('hq.invoices')->with('message', $words !== null ? ['kind' => 'stopped', 'title' => "{$made} made, not all", 'text' => $words] : $this->done($made === 0 ? 'Nothing new to bill' : "{$made} ".($made === 1 ? 'invoice is' : 'invoices are').' made', 'Each centre gets one invoice per month.'));
    }

    public function company(Request $request, ActivityLog $log): RedirectResponse
    {
        $this->allow($request, HqAbility::SetPackages);
        $country = $this->country();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'], 'address' => ['required', 'string', 'max:300'], 'vat' => ['nullable', 'string', 'regex:/'.$country->vatNumber.'/'], 'bank' => ['required', 'string', 'max:300'],
        ], ['name.*' => 'Type the name of the company.', 'address.*' => 'Type the address.', 'vat.*' => $country->vatNumberHint, 'bank.*' => 'Type the bank details.']);
        DB::table('hq_company')->upsert(['id' => 1, 'name' => $data['name'], 'address' => $data['address'], 'vat_number' => $data['vat'] ?? null, 'bank_details' => $data['bank'], 'created_at' => now(), 'updated_at' => now()], ['id'], ['name', 'address', 'vat_number', 'bank_details', 'updated_at']);
        $log->hq($this->me($request), 'company.saved');

        return to_route('hq.invoices')->with('message', $this->done('Saved', 'New invoices use it. Old ones stay as they were.'));
    }

    public function moreTime(Request $request, string $centre, Overdue $overdue): RedirectResponse
    {
        $this->allow($request, HqAbility::HandleInvoices);
        $today = $this->country()->today();
        $until = $request->validate(['until' => ['required', 'date_format:Y-m-d', 'after:'.$today->toDateString(), 'before_or_equal:'.$today->copy()->addDays(60)->toDateString()]], ['until.*' => 'Choose a day after today, at most 60 days away.'])['until'];
        $overdue->moreTime(Centre::query()->findOrFail($centre), $until, $this->me($request));

        return to_route('hq.centre', $centre)->with('message', $this->done('They have more time', 'The add-ons are open until that day.'));
    }

    public function show(Request $request, string $invoice, PackageReport $report): Response
    {
        $this->allow($request, HqAbility::HandleInvoices);

        return Inertia::render('hq/Invoice', [...$this->frame($request), 'invoice' => $report->invoice(Invoice::query()->findOrFail($invoice), $this->today()), 'today' => $this->today()]);
    }

    public function paper(Request $request, string $invoice, PackageReport $report): Response
    {
        $this->allow($request, HqAbility::HandleInvoices);

        return Inertia::render('InvoicePaper', ['invoice' => $report->invoice(Invoice::query()->findOrFail($invoice), $this->today()), 'back' => "/hq/invoices/{$invoice}"]);
    }

    public function pay(Request $request, string $invoice, Invoices $invoices): RedirectResponse
    {
        $this->allow($request, HqAbility::HandleInvoices);
        $data = $request->validate(['key' => ['required', 'uuid'], 'amount' => ['required', 'string', 'max:20'], 'day' => ['required', 'date_format:Y-m-d'], 'note' => ['nullable', 'string', 'max:200']], ['amount.*' => 'Type the amount.', 'day.*' => 'Choose the day.', 'note.*' => 'Keep it under 200 letters.']);

        try {
            $cents = Money::parse($data['amount']);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['amount' => $e->getMessage()]);
        }

        DB::transaction(fn () => $invoices->pay(Invoice::query()->findOrFail($invoice), $cents, $data['day'], $data['note'] ?? null, $data['key'], $this->country(), $this->me($request), $request->boolean('more')));

        return to_route('hq.invoice', $invoice)->with('message', $this->done('The payment is written down', 'The other side sees it too.'));
    }

    public function giveBack(Request $request, string $invoice, Invoices $invoices): RedirectResponse
    {
        $this->allow($request, HqAbility::HandleInvoices);
        $data = $request->validate(['key' => ['required', 'uuid'], 'amount' => ['required', 'string', 'max:20'], 'day' => ['required', 'date_format:Y-m-d']], ['amount.*' => 'Type the amount.', 'day.*' => 'Choose the day.']);

        try {
            $cents = Money::parse($data['amount']);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['amount' => $e->getMessage()]);
        }

        DB::transaction(fn () => $invoices->giveBack(Invoice::query()->findOrFail($invoice), $cents, $data['day'], $data['key'], $this->country(), $this->me($request)));

        return to_route('hq.invoice', $invoice)->with('message', $this->done('Written down', 'The other side sees it too.'));
    }

    public function check(Request $request, HqMoney $money): Response
    {
        $this->allow($request, HqAbility::HandleInvoices);
        $money->on() || abort(404);

        return Inertia::render('hq/MoneyCheck', [...$this->frame($request), 'check' => $money->page($this->country())]);
    }

    public function file(Request $request, HqMoney $money, ActivityLog $log): File
    {
        $this->allow($request, HqAbility::HandleInvoices);
        $money->on() || abort(404);
        $log->hq($this->me($request), 'invoice.taken');

        return Table::download($money->table($this->country()), 'hq-invoices');
    }

    public function undo(Request $request, string $invoice, string $payment, Invoices $invoices): RedirectResponse
    {
        $this->allow($request, HqAbility::HandleInvoices);
        $reason = $this->reason($request);
        DB::transaction(fn () => $invoices->undo(InvoicePayment::query()->where('invoice_id', $invoice)->findOrFail($payment), $reason, $this->country(), $this->me($request)));

        return to_route('hq.invoice', $invoice)->with('message', $this->done('The payment is undone', 'Both lines stay.'));
    }

    public function credit(Request $request, string $invoice, Invoices $invoices): RedirectResponse
    {
        $this->allow($request, HqAbility::HandleInvoices);
        $reason = $this->reason($request);
        $note = DB::transaction(fn (): Invoice => $invoices->credit(Invoice::query()->findOrFail($invoice), $reason, $this->country(), $this->me($request)));

        return to_route('hq.invoice', $invoice)->with('message', $this->done('The invoice is taken back', "Credit note {$note->number} stands next to it."));
    }

    public function vendor(Request $request, string $vendor, PackageReport $report): Response
    {
        $this->allow($request, HqAbility::HandleInvoices);
        $found = Vendor::query()->whereIn('stage', ['active', 'paused'])->findOrFail($vendor);

        return Inertia::render('hq/VendorPackage', [...$this->frame($request), 'vendor' => ['id' => $found->id, 'name' => $found->name, 'town' => $found->town, 'stage' => $found->stage], ...$report->ofVendor($found), 'months' => $this->months()]);
    }

    /** From which month a vendor pays. */
    public function vendorTerms(Request $request, string $vendor, VendorInvoices $shops): RedirectResponse
    {
        $this->allow($request, HqAbility::HandleInvoices);
        $from = $request->validate(['from' => ['nullable', 'date_format:Y-m-d', 'regex:/-01$/']], ['from.*' => 'Choose a month.'])['from'] ?? null;
        $shops->terms(Vendor::query()->whereIn('stage', ['active', 'paused'])->findOrFail($vendor), $from, $this->me($request));

        return to_route('hq.invoices.vendor', $vendor)->with('message', $this->done('Saved', $from !== null ? 'The first invoice comes at the start of that month.' : 'This vendor gets no invoices.'));
    }

    public function centre(Request $request, string $centre, PackageReport $report): Response
    {
        $this->allow($request, HqAbility::HandleInvoices);
        $found = Centre::query()->findOrFail($centre);

        return Inertia::render('hq/Centre', [
            ...$this->frame($request), 'centre' => ['id' => $found->id, 'name' => $found->name, 'opened' => $found->created_at->format('j M Y')], ...$report->ofCentre($found, null),
            'packages' => array_map(fn (array $p): array => ['key' => $p['key'], 'title' => $p['title']], $this->roles->packages()),
            'months' => $this->months(), 'maySell' => $this->me($request)->may(HqAbility::SetPackages),
        ]);
    }

    /** From which month a centre pays, and how many beds the agreement says. */
    public function terms(Request $request, string $centre, ActivityLog $log): RedirectResponse
    {
        $this->allow($request, HqAbility::HandleInvoices);
        $found = Centre::query()->findOrFail($centre);
        $data = $request->validate(['from' => ['nullable', 'date_format:Y-m-d', 'regex:/-01$/'], 'beds' => ['nullable', 'integer', 'min:1', 'max:5000']], ['from.*' => 'Choose a month.', 'beds.*' => 'Type the number of beds.']);
        DB::table('centre_accounts')->upsert(['for_centre_id' => $found->id, 'billed_from' => $data['from'] ?? null, 'beds' => $data['beds'] ?? null, 'created_at' => now(), 'updated_at' => now()], ['for_centre_id'], ['billed_from', 'beds', 'updated_at']);
        $log->hq($this->me($request), 'centre.terms', ['centre' => $found->name, 'from' => isset($data['from']) ? Carbon::parse($data['from'])->format('F Y') : 'not billed']);

        return to_route('hq.centre', $found->id)->with('message', $this->done('Saved', isset($data['from']) ? 'The first invoice comes at the start of that month.' : 'This centre gets no invoices.'));
    }

    public function package(Request $request, string $centre, Subscription $subscription): RedirectResponse
    {
        $this->allow($request, HqAbility::SetPackages);
        $package = $request->validate(['package' => ['required', Rule::in(array_column($this->roles->packages(), 'key'))]], ['package.*' => 'Choose a package.'])['package'];
        $found = Centre::query()->findOrFail($centre);
        DB::transaction(fn () => $subscription->changePackage($found, $package, $this->me($request)));

        return to_route('hq.centre', $found->id)->with('message', $this->done('The package is changed', 'It counts at once. The next invoice uses the new price.'));
    }

    /** @return list<array{day: string, title: string}> */
    private function months(): array
    {
        $first = $this->country()->today()->startOfMonth();

        return array_map(fn (int $i): array => ['day' => $first->copy()->addMonths($i)->toDateString(), 'title' => $first->copy()->addMonths($i)->format('F Y')], range(0, 12));
    }

    private function reason(Request $request): string
    {
        return trim($request->validate(['reason' => ['required', 'string', 'max:200']], ['reason.*' => 'Type the reason.'])['reason']);
    }

    private function country(): Country
    {
        return Country::of(config()->string('platform.country'));
    }

    private function today(): string
    {
        return $this->country()->today()->toDateString();
    }
}
