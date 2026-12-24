<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Centres\Centre;
use App\Connections\SendFailed;
use App\Country\Country;
use App\Online\OnlineDesk;
use App\Online\OnlinePayment;
use App\Online\Refund;
use App\Online\Refunds;
use App\Tenancy\CentreContext;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

/** Finds payments and refunds of which the call of the service never reached us. */
#[Signature('payments:watch')]
#[Description('Ask the payment services about payments and refunds that are still open')]
final class WatchPayments extends Command
{
    public function handle(CentreContext $context): int
    {
        $asked = 0;

        foreach (Centre::query()->where(['status' => 'active', 'cell' => config()->string('platform.cell')])->lazyById(200) as $centre) {
            $country = Country::of($centre->country);
            [$tries, $refunds] = $context->run($centre->id, fn (): array => [
                OnlinePayment::query()->where('state', 'open')->where('created_at', '<', now()->subMinutes(2))->oldest()->limit(200)->pluck('id')->all(),
                Refund::query()->where('state', 'sent')->oldest()->limit(200)->pluck('id')->all(),
            ]);

            // Each one on its own: one that fails must not undo the others.
            foreach ($tries as $id) {
                $asked += $this->one($context, $centre->id, fn () => app(OnlineDesk::class)->look(OnlinePayment::query()->whereKey($id)->firstOrFail(), $country));
            }

            foreach ($refunds as $id) {
                $asked += $this->one($context, $centre->id, fn () => app(Refunds::class)->push(Refund::query()->whereKey($id)->firstOrFail(), $country));
            }
        }

        $this->components->info("{$asked} asked.");

        return self::SUCCESS;
    }

    private function one(CentreContext $context, string $centre, callable $work): int
    {
        try {
            $context->run($centre, $work(...));
        } catch (SendFailed) {
            // The service is down or not connected. The next round asks again.
        } catch (Throwable $e) {
            report($e);
        }

        return 1;
    }
}
