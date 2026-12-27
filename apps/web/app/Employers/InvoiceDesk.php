<?php

declare(strict_types=1);

namespace App\Employers;

use App\Activity\ActivityLog;
use App\Bills\BillSettings;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Look\Looks;
use App\Prices\Money;
use App\Prices\VatSettings;
use App\Refusal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** One invoice in a month, from the centre to the employer. The money goes straight to the account of the centre. No name of a person stands on it. */
final readonly class InvoiceDesk
{
    public function __construct(private ActivityLog $log, private Looks $looks, private EmployerDesk $desk) {}

    /** @param  string  $month  Its first day */
    public function make(string $employerId, string $month, Centre $centre, StaffMember $me): EmployerInvoice
    {
        return DB::transaction(function () use ($employerId, $month, $centre, $me): EmployerInvoice {
            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["employer-invoices:{$centre->id}"]);
            $employer = Employer::query()->findOrFail($employerId);
            $country = Country::of($centre->country);
            $today = $this->desk->today($centre);
            $end = Carbon::parse($month)->endOfMonth()->toDateString();
            $end >= $today && throw new Refusal('This month is not over yet.');
            EmployerInvoice::query()->where(['employer_id' => $employer->id, 'month' => $month])->whereNull('credit_number')->exists() && throw new Refusal('There is an invoice for this month already.');
            $seats = $this->open($employer->id, $end)->with('group')->lockForUpdate()->get();
            $seats->isEmpty() && throw new Refusal('Nobody came who is not on an invoice yet.');
            [$settings, $vat] = [BillSettings::current(), VatSettings::current()];
            ($settings->address === null || $settings->bank_details === null) && throw new Refusal('An invoice needs the address and the bank account of the centre. The owner adds them under Bills, Settings.');
            $lines = [];

            foreach ($seats->groupBy(fn (EmployerSeat $s): string => "{$s->group->day}|{$s->group->check_name}|{$s->group->cents}|{$s->group->vat_kind}")->sortKeys() as $group) {
                $on = $group->firstOrFail()->group;
                $rate = $vat->registered && $on->vat_kind === 'standard' ? $country->vatRateOn($today) : 0;
                $amount = $on->cents * $group->count();
                $lines[] = ['day' => $on->day, 'name' => $on->check_name, 'many' => $group->count(), 'cents' => $on->cents, 'vat_rate' => $rate, 'amount' => $amount, 'vat' => Money::vatInside($amount, $rate)];
            }

            $total = array_sum(array_column($lines, 'amount'));
            $total > 100_000_000 && throw new Refusal('This invoice is too high. Ask us under Help.');
            $vat->registered && $total > $country->fullInvoiceAbove && $employer->address === null && throw new Refusal('An invoice above '.Money::text($country->fullInvoiceAbove, $country->sign).' needs the address of the employer.');
            $invoice = EmployerInvoice::create([
                'employer_id' => $employer->id, 'number' => $this->next(), 'month' => $month, 'day' => $today, 'due_on' => Carbon::parse($today)->addDays($employer->pay_days)->toDateString(), 'lines' => $lines, 'total_cents' => $total, 'vat_cents' => array_sum(array_column($lines, 'vat')), 'made_by' => $me->id,
                'details' => ['centre' => $this->looks->of($centre)->name(), 'address' => $settings->address, 'vatNumber' => $vat->registered ? $vat->number : null, 'bank' => $settings->bank_details, 'employer' => $employer->name, 'employerAddress' => $employer->address, 'employerVat' => $employer->vat_number],
            ]);
            EmployerSeat::query()->whereKey($seats->modelKeys())->update(['invoice_id' => $invoice->id]);
            $this->log->centre($me, 'employer.invoice', ['number' => "E{$invoice->number}", 'name' => $employer->name, 'amount' => Money::text($total, $country->sign)]);

            return $invoice;
        });
    }

    /** A person saw the whole amount in the account. */
    public function paid(string $id, string $day, Centre $centre, StaffMember $me): void
    {
        DB::transaction(function () use ($id, $day, $centre, $me): void {
            $invoice = $this->live($id);
            $invoice->paid_on === null || throw new Refusal('This invoice is paid already.');
            ($day > $this->desk->today($centre) || $day < $invoice->day) && throw new Refusal('Choose the day on which the money came.');
            $invoice->update(['paid_on' => $day, 'paid_by' => $me->id]);
            $this->log->centre($me, 'employer.paid', ['number' => "E{$invoice->number}"]);
        });
    }

    /** With a credit note. After that a new invoice can be made for the same visits. */
    public function credit(string $id, string $why, Centre $centre, StaffMember $me): void
    {
        DB::transaction(function () use ($id, $why, $centre, $me): void {
            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["employer-invoices:{$centre->id}"]);
            $invoice = $this->live($id);
            $invoice->paid_on === null || throw new Refusal('This invoice is paid. Give the money back first, and ask us under Help.');
            $invoice->update(['credit_number' => $this->next(), 'credit_day' => $this->desk->today($centre), 'credit_why' => $why, 'credit_by' => $me->id]);
            EmployerSeat::query()->where('invoice_id', $invoice->id)->update(['invoice_id' => null]);
            $this->log->centre($me, 'employer.credit', ['number' => "E{$invoice->number}"]);
        });
    }

    /**
     * Came, and stands on no invoice yet.
     *
     * @return Builder<EmployerSeat>
     */
    public function open(string $employerId, string $until): Builder
    {
        return EmployerSeat::query()->where('state', 'came')->whereNull('invoice_id')->whereIn('day_id', EmployerDay::query()->where('employer_id', $employerId)->where('day', '<=', $until)->select('id'));
    }

    private function live(string $id): EmployerInvoice
    {
        $invoice = EmployerInvoice::query()->lockForUpdate()->findOrFail($id);
        $invoice->credit_number === null || throw new Refusal('This invoice was taken back.');

        return $invoice;
    }

    /** Invoices and credit notes share one row of numbers, without gaps. */
    private function next(): int
    {
        return max((int) EmployerInvoice::query()->max('number'), (int) EmployerInvoice::query()->max('credit_number')) + 1;
    }
}
