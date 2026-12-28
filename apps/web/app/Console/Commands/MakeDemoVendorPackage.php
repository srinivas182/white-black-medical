<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Country\Country;
use App\Identity\Account;
use App\Identity\Phone;
use App\Packages\Invoice;
use App\Packages\InvoicePayment;
use App\Packages\VendorInvoices;
use App\Shop\Vendor;
use App\Updates\Update;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** A demo vendor that has paid one invoice, has another one that is late, and has finished half of the trial order. */
#[Signature('demo:vendor-package {phone : Phone of the admin of a demo vendor}')]
#[Description('Give a demo vendor a package with invoices on a test system')]
final class MakeDemoVendorPackage extends Command
{
    public function handle(VendorInvoices $invoices): int
    {
        if (app()->isProduction() || ! config()->boolean('platform.demo')) {
            $this->components->error('Only for test systems.');

            return self::FAILURE;
        }

        $vendor = Vendor::query()->whereRelation('members', 'account_id', Account::forPhone(Phone::from((string) $this->argument('phone')))->id)->first();

        if ($vendor === null) {
            $this->components->error('This phone has no shop.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($vendor, $invoices): void {
            DB::select("select pg_advisory_xact_lock(hashtext('demo:centre'))");
            $row = Update::query()->firstOrNew(['key' => VendorInvoices::UPDATE], ['state' => 'running', 'percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
            $row->fill(['first' => array_values(array_unique([...$row->first, $vendor->id]))])->save();
            $today = now(Country::zone());
            $month = $today->copy()->startOfMonth();
            $vendor->update(['decided_at' => $month->copy()->subMonths(4)]);
            DB::table('vendor_terms')->upsert(['vendor_id' => $vendor->id, 'billed_from' => $month->copy()->subMonths(2)->toDateString(), 'address' => "14 Example Road\nDurban\n4001", 'created_at' => now(), 'updated_at' => now()], ['vendor_id'], ['billed_from', 'address', 'updated_at']);
            DB::select("select pg_advisory_xact_lock(hashtext('hq-invoices'))");

            foreach ([2, 1] as $ago) {
                $first = $month->copy()->subMonths($ago)->toDateString();
                $sum = $invoices->sum($vendor, $first);
                $invoice = Invoice::create([
                    'number' => (int) Invoice::query()->max('number') + 1, 'vendor_id' => $vendor->id, 'month' => $first, 'day' => $first, 'due_day' => $month->copy()->subMonths($ago)->addDays(14)->toDateString(), 'total_cents' => $sum['total'], 'vat_cents' => (int) round($sum['total'] * 15 / 115),
                    'details' => ['from' => ['name' => 'Example Company', 'address' => 'Pretoria', 'vat' => '4123456789', 'bank' => 'Example Bank 1'], 'to' => ['name' => $vendor->company, 'address' => "14 Example Road\nDurban\n4001", 'vat' => $vendor->vat_number], 'lines' => $sum['lines'], 'vatRate' => 1500],
                ]);
                $ago === 2 && InvoicePayment::create(['invoice_id' => $invoice->id, 'amount_cents' => $sum['total'], 'day' => $invoice->due_day, 'note' => null, 'key' => (string) Str::uuid(), 'written_by' => 'Lindiwe Maseko']);
            }

            foreach ([['order', true, 'The message came after a minute.'], ['yes', true, 'With a day.'], ['send', false, 'The label did not print on the small printer.']] as $i => [$step, $ok, $words]) {
                DB::table('vendor_trials')->insert(['id' => (string) Str::uuid7(), 'vendor_id' => $vendor->id, 'step' => $step, 'ok' => $ok, 'words' => $words, 'by' => 'Lindiwe Maseko', 'key' => (string) Str::uuid(), 'created_at' => now()->subHours(5 - $i)]);
            }
        });
        $this->components->info('The vendor has a package.');

        return self::SUCCESS;
    }
}
