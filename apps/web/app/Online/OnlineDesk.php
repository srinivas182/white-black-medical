<?php

declare(strict_types=1);

namespace App\Online;

use App\Bills\Bill;
use App\Bills\CashDesk;
use App\Connections\Catalogue;
use App\Connections\CentreConnection;
use App\Connections\Connections;
use App\Connections\SendFailed;
use App\Country\Country;
use App\OwnPart\OwnMoney;
use App\Refusal;

/**
 * Online payments of the current centre. The money goes from the patient to the account of the centre at the service.
 * We ask the service what happened and write it on the bill, once.
 */
final readonly class OnlineDesk
{
    /** A page to pay on is used again for some minutes, so two taps do not make two payments. */
    private const int SAME_PAGE_MINUTES = 20;

    public const int WATCH_HOURS = 24;

    public function __construct(private Connections $connections, private Catalogue $catalogue, private CashDesk $desk, private OwnMoney $money) {}

    /** @return ?string The page of the service. Null: the bill needs no payment any more. */
    public function start(Bill $bill, Country $country, string $back): ?string
    {
        $this->lock($bill);
        $connection = $this->connections->forPayments() ?? throw new Refusal('Online payment is off at the moment. Ask the centre how you can pay.');

        // Did somebody pay a minute ago in another window? Without an answer nobody pays a second time.
        foreach ($this->watched($bill) as $before) {
            try {
                $this->look($before, $country);
            } catch (SendFailed) {
                throw new Refusal('The payment service does not answer now. Try again in a few minutes.');
            }
        }

        // Not more than the patient has to pay now. The rest can still come from the medical aid.
        $open = $this->money->due($bill->load(['payments', 'creditNote']));

        if ($bill->corrects_id !== null || $open <= 0) {
            return null;
        }

        $same = OnlinePayment::query()->where(['bill_id' => $bill->id, 'state' => 'open', 'amount_cents' => $open, 'service' => $connection->service])->where('created_at', '>', now()->subMinutes(self::SAME_PAGE_MINUTES))->whereNotNull('page')->latest()->first();

        if ($same?->page !== null) {
            return $same->page;
        }

        $try = OnlinePayment::create(['bill_id' => $bill->id, 'service' => $connection->service, 'amount_cents' => $open, 'currency' => $country->currency]);

        try {
            $page = $this->catalogue->payments($connection->service)->start($connection->keys, $try->id, $open, $country->currency, $back);
        } catch (SendFailed $failed) {
            report($failed);

            throw new Refusal('The payment page does not open now. Nothing was paid. Try again in a few minutes.');
        }

        $try->update(['page' => $page]);

        return $page;
    }

    /**
     * Asks the service and writes a payment once. A call or a browser that says "paid" is only a reason to ask.
     *
     * @throws SendFailed
     */
    public function look(OnlinePayment $try, Country $country): OnlinePayment
    {
        $try = OnlinePayment::query()->lockForUpdate()->findOrFail($try->id);

        if ($try->state === 'paid') {
            return $try;
        }

        $answer = $this->catalogue->payments($try->service)->look($this->account($try)->keys, $try->id);

        if ($answer->state === 'paid') {
            if ($answer->currency !== $try->currency || $answer->cents < 1) {
                throw new SendFailed('The service gave an amount we do not understand.');
            }

            $payment = $this->desk->online(Bill::query()->findOrFail($try->bill_id), $answer->cents, $try->id, $country);
            $try->update(['state' => 'paid', 'amount_cents' => $answer->cents, 'payment_id' => $payment->id, 'page' => null]);
        } elseif ($answer->state === 'failed') {
            $try->update(['state' => 'failed', 'page' => null]);
        } elseif ($try->created_at->lt(now()->subHours(self::WATCH_HOURS))) {
            // If the service still calls later, the payment is written after all.
            $try->update(['state' => 'ended', 'page' => null]);
        }

        return $try;
    }

    /** @return iterable<OnlinePayment> */
    public function watched(?Bill $bill = null): iterable
    {
        return OnlinePayment::query()->where('state', 'open')->when($bill !== null, fn ($q) => $q->where('bill_id', $bill?->id))->oldest()->limit(200)->get();
    }

    /** True: no real money moves. The page says so. */
    public function isPractice(): bool
    {
        $connection = $this->connections->forPayments();

        return $connection !== null && $this->catalogue->payments($connection->service)->isPractice($connection->keys);
    }

    /**
     * The account the money went to. After a change to another service the old payments cannot be asked for.
     *
     * @throws SendFailed
     */
    public function account(OnlinePayment $try): CentreConnection
    {
        return CentreConnection::query()->where(['kind' => 'online', 'service' => $try->service])->first() ?? throw new SendFailed('This was paid through a service that is not connected any more.');
    }

    private function lock(Bill $bill): void
    {
        $bill->getConnection()->select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["online:{$bill->id}"]);
    }
}
