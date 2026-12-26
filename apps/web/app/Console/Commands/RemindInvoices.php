<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Centres\Centre;
use App\Packages\Invoice;
use App\Packages\LateReminders;
use App\Packages\VendorInvoices;
use App\Shop\Vendor;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

#[Signature('invoices:remind')]
#[Description('Warn centres with a late invoice, before their add-ons close')]
final class RemindInvoices extends Command
{
    public function handle(LateReminders $late, VendorInvoices $shops): int
    {
        $sent = 0;

        foreach (Centre::query()->where(['status' => 'active', 'cell' => config()->string('platform.cell')])->lazyById(200) as $centre) {
            try {
                $sent += DB::transaction(fn (): int => $late->remind($centre));
            } catch (Throwable $e) {
                report($e);
            }
        }

        foreach (Vendor::query()->whereIn('id', Invoice::query()->whereNotNull('vendor_id')->select('vendor_id'))->lazyById(200) as $vendor) {
            try {
                $sent += DB::transaction(fn (): int => $shops->remind($vendor));
            } catch (Throwable $e) {
                report($e);
            }
        }

        $this->components->info("{$sent} reminders.");

        return self::SUCCESS;
    }
}
