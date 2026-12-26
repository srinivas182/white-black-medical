<?php

declare(strict_types=1);

namespace App\Online;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Bills\Bill;
use App\Bills\CashDesk;
use App\Bills\Drawers;
use App\Centres\StaffMember;
use App\Connections\Catalogue;
use App\Connections\SendFailed;
use App\Country\Country;
use App\Prices\Money;
use App\Refusal;
use App\Tenancy\CentreContext;

/** Reception asks, the owner or practice manager says yes, the service gives the money back to where it came from. */
final readonly class Refunds
{
    public function __construct(private OnlineDesk $online, private Catalogue $catalogue, private CashDesk $desk, private Drawers $drawers, private ActivityLog $log, private CentreContext $context) {}

    public function ask(OnlinePayment $try, int $cents, string $reason, string $key, Country $country, StaffMember $by): Refund
    {
        // One at a time per payment, so two people never give back more than was paid.
        $try = OnlinePayment::query()->lockForUpdate()->findOrFail($try->id);
        $known = Refund::query()->where('key', $key)->first();

        if ($known !== null) {
            return $known;
        }

        // The desk can have given it back in cash or by transfer. Nobody gives back more than the centre holds.
        $this->drawers->oneAtATime();
        $left = $this->left($try);

        if ($left <= 0) {
            throw new Refusal('Everything of this payment is given back already.');
        }

        if ($cents < 1 || $cents > $left) {
            throw new Refusal('Type an amount up to '.Money::text($left, $country->sign).'. That is what can still be given back.');
        }

        $refund = Refund::create(['online_payment_id' => $try->id, 'bill_id' => $try->bill_id, 'amount_cents' => $cents, 'reason' => $reason, 'key' => $key, 'asked_by' => $by->id]);
        $this->note($refund, 'refund.asked', $country, $by, ['why' => $reason]);

        if ($by->may(Ability::GiveMoneyBack)) {
            $this->answer($refund, true, $country, $by);
        }

        return $refund->refresh();
    }

    public function answer(Refund $refund, bool $yes, Country $country, StaffMember $by): void
    {
        $refund = Refund::query()->lockForUpdate()->findOrFail($refund->id);

        if ($refund->state !== 'waiting') {
            throw new Refusal('Somebody else has answered already.');
        }

        $refund->update(['state' => $yes ? 'sent' : 'refused', 'decided_by' => $by->id]);
        $this->note($refund, $yes ? 'refund.yes' : 'refund.no', $country, $by);
        $yes && SendRefund::dispatch($this->context->requireCentreId(), $refund->id)->afterCommit();
    }

    /** Called by the queue and by the watch. Goes on where it stopped. */
    public function push(Refund $refund, Country $country): void
    {
        $refund = Refund::query()->lockForUpdate()->findOrFail($refund->id);

        if ($refund->state !== 'sent') {
            return;
        }

        $try = OnlinePayment::query()->findOrFail($refund->online_payment_id);

        try {
            $keys = $this->online->account($try)->keys;
            $service = $this->catalogue->payments($try->service);

            if ($refund->accepted_at === null) {
                $service->giveBack($keys, $try->id, $refund->id, $refund->amount_cents, $try->currency);
                $refund->update(['accepted_at' => now(), 'note' => null]);
            }

            $state = $service->lookBack($keys, $refund->id, $refund->amount_cents);
        } catch (SendFailed $failed) {
            // Down for a moment: the watch tries again with the same number. A question that fails says nothing about the money.
            $lost = ! $failed->later && $refund->accepted_at === null;
            $refund->update(['note' => $failed->getMessage(), ...($lost ? ['state' => 'failed'] : [])]);
            $lost && $this->note($refund, 'refund.failed', $country, null, ['why' => $failed->getMessage()]);

            return;
        }

        if ($state === 'done') {
            $this->desk->onlineBack(Bill::query()->findOrFail($refund->bill_id), $refund->amount_cents, $refund->reason, $refund->id, $country);
            $refund->update(['state' => 'done', 'note' => null]);
        } elseif ($state === 'failed') {
            $refund->update(['state' => 'failed', 'note' => 'The bank did not take the money back. Give it back another way.']);
            $this->note($refund, 'refund.failed', $country, null, ['why' => (string) $refund->note]);
        }
    }

    /** Asked for or sent, but not back yet. */
    public static function coming(string $billId): int
    {
        return (int) Refund::query()->where('bill_id', $billId)->whereIn('state', ['waiting', 'sent'])->sum('amount_cents');
    }

    /** What can still be given back of a payment. */
    public function left(OnlinePayment $try): int
    {
        if ($try->state !== 'paid') {
            return 0;
        }

        $ofThis = $try->amount_cents - (int) Refund::query()->where('online_payment_id', $try->id)->whereIn('state', ['waiting', 'sent', 'done'])->sum('amount_cents');

        return max(0, min($ofThis, CashDesk::held($try->bill_id) - self::coming($try->bill_id)));
    }

    /** @param  array<string, string>  $more */
    private function note(Refund $refund, string $action, Country $country, ?StaffMember $by, array $more = []): void
    {
        $bill = Bill::query()->findOrFail($refund->bill_id);
        $this->log->centre($by, $action, ['amount' => Money::text($refund->amount_cents, $country->sign), 'number' => (string) $bill->number, ...$more], 'Payment service', $bill->patient_id);
    }
}
