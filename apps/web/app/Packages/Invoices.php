<?php

declare(strict_types=1);

namespace App\Packages;

use App\Access\RoleBook;
use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Identity\HqMember;
use App\Messages\Messenger;
use App\Prices\Money;
use App\Refusal;
use App\Tenancy\CentreContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** One invoice per centre and month, for the package and the add-ons. HQ takes nothing from what a centre earns. */
final readonly class Invoices
{
    private const int DUE_DAYS = 14;

    /** Who is counted when a package is per doctor. All other staff are free. */
    private const array DOCTORS = ['doctor-and-solo-gp', 'dentist-and-oral-hygienist'];

    private const array UNITS = ['doctor' => 'doctor', 'bed' => 'bed', 'site' => 'site', 'centre' => 'centre'];

    public function __construct(private PriceBook $prices, private Modules $modules, private RoleBook $book, private CentreContext $context, private ActivityLog $log, private Messenger $messenger) {}

    /**
     * What this centre pays for a month that starts on this day.
     *
     * @return array{lines: list<array{title: string, units: int, unit: string, price: int, amount: int}>, total: int, missing: ?string}
     */
    public function sum(Centre $centre, string $first): array
    {
        $per = $this->book->package($centre->package)['per'];
        $units = match ($per) {
            'doctor' => max(1, $this->doctors($centre)), 'bed' => (int) DB::table('centre_accounts')->where('for_centre_id', $centre->id)->value('beds'), default => 1
        };
        $lines = [];
        $wanted = [["package:{$centre->package}", $units, self::UNITS[$per]]];

        foreach ($this->modules->addons($centre) as $module) {
            // The month in which it was bought is free.
            // One that ends before this month is not billed. One that came into the package is not billed twice.
            $goesOn = DB::table('centre_addons')->where(['for_centre_id' => $centre->id, 'module' => $module])->where('from_day', '<', $first)->where(fn ($q) => $q->whereNull('until_day')->orWhere('until_day', '>=', $first))->exists();
            $goesOn && ! in_array($module, $this->prices->modulesOf($centre->package), true) && $wanted[] = ["module:{$module}", 1, 'centre'];
        }

        foreach ($wanted as [$item, $n, $unit]) {
            $price = $this->prices->price($item, $first);
            $lines[] = ['title' => $this->prices->title($item), 'units' => $n, 'unit' => $unit, 'price' => $price['cents'], 'amount' => $n * $price['cents']];
        }

        return ['lines' => $lines, 'total' => array_sum(array_column($lines, 'amount')), 'missing' => $units < 1 ? 'The number of beds is missing.' : null];
    }

    /**
     * Safe to call each day: a month is billed once.
     *
     * @return ?Invoice Null: nothing to bill.
     */
    public function make(Centre $centre): ?Invoice
    {
        $country = Country::of($centre->country);
        $today = $country->today();
        $first = $today->copy()->startOfMonth()->toDateString();
        $account = DB::table('centre_accounts')->where('for_centre_id', $centre->id)->first();

        if ($account === null || $account->billed_from === null || $account->billed_from > $first) {
            return null;
        }

        return DB::transaction(function () use ($centre, $country, $today, $first, $account): ?Invoice {
            // One after the other, so the numbers have no holes.
            DB::select("select pg_advisory_xact_lock(hashtext('hq-invoices'))");

            if (Invoice::query()->where(['for_centre_id' => $centre->id, 'month' => $first])->whereNull('corrects_id')->whereDoesntHave('creditNote')->exists()) {
                return null;
            }

            $company = DB::table('hq_company')->first() ?? throw new Refusal('First fill in the details of our company.');
            $sum = $this->sum($centre, $first);

            if ($sum['missing'] !== null) {
                throw new Refusal("{$centre->name}: {$sum['missing']}");
            }

            if ($sum['total'] === 0) {
                return null;
            }

            $rate = $company->vat_number === null ? 0 : $country->vatRateOn($today->toDateString());
            $invoice = Invoice::create([
                'number' => (int) Invoice::query()->max('number') + 1, 'for_centre_id' => $centre->id, 'month' => $first, 'day' => $today->toDateString(), 'due_day' => $today->copy()->addDays(self::DUE_DAYS)->toDateString(),
                'total_cents' => $sum['total'], 'vat_cents' => Money::vatInside($sum['total'], $rate),
                'details' => [
                    'from' => ['name' => $company->name, 'address' => $company->address, 'vat' => $company->vat_number, 'bank' => $company->bank_details],
                    'to' => ['name' => $account->name ?? $centre->name, 'address' => $account->address, 'vat' => $account->vat_number], 'lines' => $sum['lines'], 'vatRate' => $rate,
                ],
            ]);
            $this->tell($centre, $invoice, $country);

            return $invoice;
        });
    }

    public function credit(Invoice $invoice, string $reason, Country $country, HqMember $by): Invoice
    {
        DB::select("select pg_advisory_xact_lock(hashtext('hq-invoices'))");
        $invoice->refresh();

        if ($invoice->corrects_id !== null || $invoice->creditNote()->exists()) {
            throw new Refusal('This invoice is taken back already.');
        }

        $today = $country->today()->toDateString();
        $note = Invoice::create([
            'number' => (int) Invoice::query()->max('number') + 1, 'corrects_id' => $invoice->id, 'for_centre_id' => $invoice->for_centre_id, 'month' => $invoice->month, 'day' => $today, 'due_day' => $today,
            'total_cents' => -$invoice->total_cents, 'vat_cents' => -$invoice->vat_cents, 'details' => [...$invoice->details, 'reason' => $reason],
        ]);
        $this->log->hq($by, 'invoice.credited', ['number' => (string) $invoice->number, 'why' => $reason]);

        return $note;
    }

    /** Written down by hand after the money stands on the bank statement of HQ. */
    public function pay(Invoice $invoice, int $cents, string $day, ?string $note, string $key, Country $country, HqMember $by, bool $more = false): void
    {
        Invoice::query()->getConnection()->select("select pg_advisory_xact_lock(hashtext('hq-invoices'))");

        if (InvoicePayment::query()->where('key', $key)->exists()) {
            return;
        }

        $open = $invoice->refresh()->open();

        // Paid a second time: the money is on our account, so it has to stand here. Then the invoice says what to give back.
        if ($invoice->corrects_id !== null || ($open <= 0 && ! $more)) {
            throw new Refusal('Nothing is open on this invoice.');
        }

        if ($cents < 1 || ($cents > $open && ! $more)) {
            throw new Refusal('Type an amount up to '.Money::text($open, $country->sign).'. That is what is still open.');
        }

        if ($day > $country->today()->toDateString() || $day < $invoice->day) {
            throw new Refusal('Choose a day from '.Carbon::parse($invoice->day)->format('j M').' until today.');
        }

        InvoicePayment::create(['invoice_id' => $invoice->id, 'amount_cents' => $cents, 'day' => $day, 'note' => $note, 'key' => $key, 'written_by' => $by->name]);
        $this->log->hq($by, 'invoice.paid', ['number' => (string) $invoice->number, 'amount' => Money::text($cents, $country->sign)]);
    }

    /** HQ has sent money back at its bank. Never more than it holds too much. */
    public function giveBack(Invoice $invoice, int $cents, string $day, string $key, Country $country, HqMember $by): void
    {
        Invoice::query()->getConnection()->select("select pg_advisory_xact_lock(hashtext('hq-invoices'))");

        if (InvoicePayment::query()->where('key', $key)->exists()) {
            return;
        }

        $owed = -$invoice->refresh()->open();

        if ($owed <= 0) {
            throw new Refusal('There is nothing to give back on this invoice.');
        }

        if ($cents < 1 || $cents > $owed) {
            throw new Refusal('Type an amount up to '.Money::text($owed, $country->sign).'.');
        }

        if ($day > $country->today()->toDateString() || $day < $invoice->day) {
            throw new Refusal('Choose a day from '.Carbon::parse($invoice->day)->format('j M').' until today.');
        }

        InvoicePayment::create(['invoice_id' => $invoice->id, 'amount_cents' => -$cents, 'day' => $day, 'note' => 'Given back', 'key' => $key, 'written_by' => $by->name]);
        $this->log->hq($by, 'invoice.back', ['number' => (string) $invoice->number, 'amount' => Money::text($cents, $country->sign)]);
    }

    public function undo(InvoicePayment $payment, string $reason, Country $country, HqMember $by): void
    {
        Invoice::query()->getConnection()->select("select pg_advisory_xact_lock(hashtext('hq-invoices'))");

        if ($payment->undoes_id !== null || InvoicePayment::query()->where('undoes_id', $payment->id)->exists()) {
            throw new Refusal('This payment is undone already.');
        }

        // Else the same money goes back twice: once at the bank, once here.
        if ($payment->amount_cents > 0 && InvoicePayment::query()->where('invoice_id', $payment->invoice_id)->where('amount_cents', '<', 0)->whereNull('undoes_id')->whereNotIn('id', InvoicePayment::query()->whereNotNull('undoes_id')->select('undoes_id'))->exists()) {
            throw new Refusal('Money was given back for this invoice already. Undo that line first.');
        }

        InvoicePayment::create(['invoice_id' => $payment->invoice_id, 'amount_cents' => -$payment->amount_cents, 'day' => $country->today()->toDateString(), 'note' => $reason, 'undoes_id' => $payment->id, 'key' => (string) str()->uuid(), 'written_by' => $by->name]);
        $this->log->hq($by, 'invoice.undone', ['number' => (string) Invoice::query()->findOrFail($payment->invoice_id)->number, 'why' => $reason]);
    }

    /** Only the number leaves the centre, no names. */
    private function doctors(Centre $centre): int
    {
        return $this->context->run($centre->id, fn (): int => StaffMember::query()->where('status', 'active')->get(['id', 'centre_id', 'roles'])->filter(fn (StaffMember $m): bool => array_intersect($m->roles, self::DOCTORS) !== [])->count());
    }

    private function tell(Centre $centre, Invoice $invoice, Country $country): void
    {
        $phones = $this->context->run($centre->id, fn (): array => StaffMember::query()->where('status', 'active')->get()->filter(fn (StaffMember $m): bool => $m->isOwner())->pluck('phone')->all());

        foreach ($phones as $phone) {
            $this->messenger->fromHq('platform_invoice', ['centre' => $centre->name, 'number' => (string) $invoice->number, 'total' => Money::text($invoice->total_cents, $country->sign), 'link' => route('centre.package')], $phone, "invoice:{$invoice->id}");
        }
    }
}
