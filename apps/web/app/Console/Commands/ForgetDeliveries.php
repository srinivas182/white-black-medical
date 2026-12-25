<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Buying\OrderReturn;
use App\Buying\ReturnDesk;
use App\Delivery\Delivery;
use App\Delivery\DeliveryRules;
use App\Delivery\Proofs;
use App\Delivery\SetupJob;
use App\Service\Loan;
use App\Service\LoanDesk;
use Illuminate\Console\Command;

/** Where a driver was is needed for a quarrel about one delivery, not for ever. */
final class ForgetDeliveries extends Command
{
    protected $signature = 'deliveries:forget';

    protected $description = 'Deletes old places and photos of deliveries';

    public function handle(DeliveryRules $rules, Proofs $proofs): int
    {
        Delivery::query()->whereNotNull('spot')->where('heard_at', '<', now()->subDays($rules->number('placeDays')))->update(['spot' => null]);
        $old = now()->subDays($rules->number('photoDays'));
        Delivery::query()->where('photo', true)->where('heard_at', '<', $old)->lazyById(200)->each(fn (Delivery $d) => $proofs->forget($d));
        // The photo of a machine belongs to its certificate, so it stays with it.
        SetupJob::query()->where(['photo' => true, 'stage' => 'unsafe'])->where('updated_at', '<', $old)->lazyById(200)->each(fn (SetupJob $j) => $proofs->forget($j));

        // Goods that came back and loans: a year after the end nobody argues any more.
        OrderReturn::query()->where('taken_photo', true)->where('taken_at', '<', $old)->whereNotIn('stage', ['agreed', 'referee'])->lazyById(200)->each(function (OrderReturn $r) use ($proofs): void {
            $proofs->forgetAt(ReturnDesk::photo($r));
            $r->update(['taken_photo' => false]);
        });
        Loan::query()->where('stage', 'back')->where('back_at', '<', $old)->where(fn ($q) => $q->where('out_photo', true)->orWhere('back_photo', true))->lazyById(200)->each(function (Loan $l) use ($proofs): void {
            $proofs->forgetAt(LoanDesk::photo($l, 'out'));
            $proofs->forgetAt(LoanDesk::photo($l, 'back'));
            $l->update(['out_photo' => false, 'back_photo' => false]);
        });

        return self::SUCCESS;
    }
}
