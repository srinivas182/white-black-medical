<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Centres\Centre;
use App\Packages\Invoices;
use App\Packages\VendorInvoices;
use App\Refusal;
use App\Shop\Vendor;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

/** Runs each morning. A centre that starts in the middle of the month is not billed for it. */
#[Signature('invoices:make')]
#[Description('Make the invoices of this month for packages and add-ons')]
final class MakeInvoices extends Command
{
    public function handle(Invoices $invoices, VendorInvoices $shops): int
    {
        $made = 0;

        foreach (Centre::query()->where(['status' => 'active', 'cell' => config()->string('platform.cell')])->lazyById(200) as $centre) {
            try {
                $invoices->make($centre) === null ?: $made++;
            } catch (Refusal $refusal) {
                $this->components->warn($refusal->getMessage());
            } catch (Throwable $e) {
                report($e);
            }
        }

        foreach (Vendor::query()->where('stage', 'active')->lazyById(200) as $vendor) {
            try {
                $shops->make($vendor) === null ?: $made++;
            } catch (Refusal $refusal) {
                $this->components->warn($refusal->getMessage());
            } catch (Throwable $e) {
                report($e);
            }
        }

        $this->components->info("{$made} invoices.");

        return self::SUCCESS;
    }
}
