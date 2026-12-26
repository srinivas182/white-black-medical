<?php

declare(strict_types=1);

namespace App\Packages;

use App\Activity\ActivityLog;
use App\Country\Country;
use App\Identity\HqMember;
use App\Messages\Messenger;
use App\Prices\Money;
use App\Refusal;
use App\Shop\Vendor;
use App\Shop\VendorMember;
use App\Updates\Updates;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** One invoice per vendor and month, for the shop and its branches. HQ takes nothing from what a vendor sells. */
final readonly class VendorInvoices
{
    public const string UPDATE = 'vendor-package';

    public function __construct(private Invoices $invoices, private PriceBook $prices, private VendorPlan $plan, private Messenger $messenger, private ActivityLog $log, private Updates $updates) {}

    /** @return array{lines: list<array{title: string, units: int, unit: string, price: int, amount: int}>, total: int, missing: ?string} */
    public function sum(Vendor $vendor, string $first): array
    {
        $more = max(0, $vendor->branches()->where('open', true)->count() - 1);
        $lines = [];

        foreach ([['store', 1], ['branch', $more]] as [$key, $units]) {
            $price = $this->prices->price("vendor:{$key}", $first)['cents'];
            $units > 0 && $lines[] = ['title' => $this->plan->items[$key]['title'], 'units' => $units, 'unit' => $this->plan->items[$key]['unit'], 'price' => $price, 'amount' => $units * $price];
        }

        return ['lines' => $lines, 'total' => array_sum(array_column($lines, 'amount')), 'missing' => null];
    }

    /** From which month a vendor pays. */
    public function terms(Vendor $vendor, ?string $from, HqMember $by): void
    {
        $from !== null && ! $this->updates->has(self::UPDATE, $vendor) && throw new Refusal('This vendor has no page for its invoices yet. First switch on "Package of a vendor", under Updates.');
        $this->save($vendor, ['billed_from' => $from]);
        $this->log->hq($by, 'vendor.terms', ['vendor' => $vendor->name, 'from' => $from === null ? 'not billed' : Carbon::parse($from)->format('F Y')]);
    }

    public function address(Vendor $vendor, string $address): void
    {
        $this->save($vendor, ['address' => $address]);
    }

    /**
     * Safe to call each day: a month is billed once.
     *
     * @return ?Invoice Null: nothing to bill
     */
    public function make(Vendor $vendor): ?Invoice
    {
        $country = Country::of($vendor->country);
        $first = $country->today()->startOfMonth();
        $terms = DB::table('vendor_terms')->where('vendor_id', $vendor->id)->first();

        // The month in which a shop opens, or opens again, is free. A closed shop pays nothing.
        if ($terms === null || $terms->billed_from === null || $terms->billed_from > $first->toDateString() || $vendor->stage !== 'active' || $vendor->decided_at?->gte($first)) {
            return null;
        }

        $sum = $this->sum($vendor, $first->toDateString());
        $invoice = $this->invoices->issue(['vendor_id' => $vendor->id], $first->toDateString(), $country, ['name' => $vendor->company, 'address' => $terms->address, 'vat' => $vendor->vat_number], $sum['lines']);
        $invoice !== null && $this->tell($vendor, $invoice, 'platform_invoice', ['total' => Money::text($invoice->total_cents, $country->sign)]);

        return $invoice;
    }

    /** Three messages, then a person of HQ talks to them. Nothing closes by itself: centres wait for goods. */
    public function remind(Vendor $vendor): int
    {
        $country = Country::of($vendor->country);
        $today = $country->today()->toDateString();
        $sent = 0;

        foreach (Invoice::query()->with(['payments', 'creditNote'])->where('vendor_id', $vendor->id)->whereNull('corrects_id')->where('due_day', '<', $today)->orderBy('number')->get() as $invoice) {
            $late = (int) Carbon::parse($invoice->due_day)->diffInDays(Carbon::parse($today));
            $step = count(array_filter($this->plan->tellDays, fn (int $d): bool => $late >= $d));

            // After a morning without the scheduler only the newest step is told, not all at once.
            if ($invoice->state($today) !== 'late' || $step === 0 || DB::table('vendor_invoice_tells')->where('invoice_id', $invoice->id)->where('step', '>=', $step)->exists()) {
                continue;
            }

            DB::table('vendor_invoice_tells')->insert(['invoice_id' => $invoice->id, 'step' => $step, 'created_at' => now()]);
            $sent += $this->tell($vendor, $invoice, 'vendor_invoice_late', ['open' => Money::text($invoice->open(), $country->sign)]);
        }

        return $sent;
    }

    /**
     * Only admins hear of money.
     *
     * @param  array<string, string>  $more
     */
    private function tell(Vendor $vendor, Invoice $invoice, string $template, array $more): int
    {
        $admins = $vendor->members()->where(['role' => VendorMember::ADMIN, 'status' => 'active'])->get();

        foreach ($admins as $admin) {
            $this->messenger->fromHq($template, ['centre' => $vendor->name, 'number' => (string) $invoice->number, 'link' => route('sign-in'), ...$more], $admin->phone, "invoice:{$invoice->id}");
        }

        return $admins->count();
    }

    /** @param  array<string, ?string>  $values */
    private function save(Vendor $vendor, array $values): void
    {
        DB::table('vendor_terms')->upsert(['vendor_id' => $vendor->id, ...$values, 'created_at' => now(), 'updated_at' => now()], ['vendor_id'], [...array_keys($values), 'updated_at']);
    }
}
