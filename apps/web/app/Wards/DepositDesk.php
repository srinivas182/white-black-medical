<?php

declare(strict_types=1);

namespace App\Wards;

use App\Access\Ability;
use App\AfterCare\CareFirst;
use App\Bills\Bill;
use App\Bills\CashDesk;
use App\Bills\Drawers;
use App\Bills\PayWay;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Online\Refunds;
use App\Prices\Money;
use App\Refusal;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

/**
 * Deposits before a stay. Money lies in the drawer or in the account of the hospital, we only write it down.
 * What is left goes to a bill of the same person, or back.
 */
final readonly class DepositDesk
{
    /** By hand. A medical aid pays no deposit, and the payment service knows only bills. */
    public const array WAYS = [PayWay::Cash, PayWay::Card, PayWay::BankTransfer];

    public function __construct(private AdmissionDesk $desk, private Drawers $drawers, private CashDesk $cash, private CareFirst $first) {}

    /** The hospital says how much. 0: none any more. */
    public function ask(string $id, int $cents, ?string $words, Country $country, StaffMember $me): void
    {
        $of = Admission::query()->findOrFail($id);
        $cents > 0 && $this->first->stop($this->desk->patient($of)->id);
        DepositAsk::create(['admission_id' => $of->id, 'cents' => $cents, 'words' => $words, 'made_by' => $me->id]);
        $this->desk->say('admission.asked', $of, $me, ['amount' => Money::text($cents, $country->sign)]);
    }

    public function receive(string $id, PayWay $way, int $cents, string $key, Country $country, StaffMember $me): void
    {
        DB::transaction(function () use ($id, $way, $cents, $key, $country, $me): void {
            $this->drawers->oneAtATime();
            $of = Admission::query()->findOrFail($id);

            if (StayMoney::query()->where('key', $key)->exists()) {
                return;
            }

            $this->first->stop($this->desk->patient($of)->id);
            $this->mayTouch($way, $me);
            $cents > 0 || throw new Refusal('Type an amount.');
            $this->write($of, $way, $cents, null, $this->drawers->forMoney($way, $me), null, $key, $country, $me);
            $this->desk->say('admission.received', $of, $me, ['amount' => Money::text($cents, $country->sign), 'way' => mb_strtolower($way->label())]);
        });
    }

    /** Never more than what is held in this way. Else a card payment would leave as cash, and nobody could follow it. */
    public function giveBack(string $id, PayWay $way, int $cents, string $why, string $key, Country $country, StaffMember $me): void
    {
        DB::transaction(function () use ($id, $way, $cents, $why, $key, $country, $me): void {
            $this->drawers->oneAtATime();
            $of = Admission::query()->findOrFail($id);

            if (StayMoney::query()->where('key', $key)->exists()) {
                return;
            }

            $this->mayTouch($way, $me);
            $held = self::held($of->id)[$way->value] ?? 0;
            $cents > 0 && $cents <= $held || throw new Refusal($held > 0 ? 'Type an amount up to '.Money::text($held, $country->sign).'. That is what came by '.mb_strtolower($way->label()).'.' : 'No deposit came by '.mb_strtolower($way->label()).'. Give it back the way it came.');
            $this->write($of, $way, -$cents, null, $this->drawers->forMoney($way, $me), $why, $key, $country, $me);
            $this->desk->say('admission.given_back', $of, $me, ['amount' => Money::text($cents, $country->sign), 'way' => mb_strtolower($way->label())]);
        });
    }

    /** The deposit pays a bill of the same person, at most so much as this person has to pay. Out of the deposits and into the bill, in the same drawer, so no money moves. */
    public function toBill(string $id, string $bill, string $key, Country $country, StaffMember $me, ?int $most = null): int
    {
        return DB::transaction(function () use ($id, $bill, $key, $country, $me, $most): int {
            $this->drawers->oneAtATime();
            $of = Admission::query()->findOrFail($id);
            $to = Bill::query()->where('patient_id', $this->desk->patient($of)->id)->findOrFail($bill);
            $done = 0;

            foreach (self::held($of->id) as $way => $held) {
                $step = Uuid::uuid5($key, $way)->toString();
                $cents = min($held, max(0, $to->refresh()->open()), $most === null ? PHP_INT_MAX : max(0, $most - $done));

                if ($cents === 0 || StayMoney::query()->where('key', $step)->exists()) {
                    continue;
                }

                $payment = $this->cash->receive($to, PayWay::from($way), $cents, $step, $country, $me);
                $this->write($of, PayWay::from($way), -$cents, $payment->id, $payment->drawer_id, null, $step, $country, $me);
                $done += $cents;
            }

            $done > 0 || StayMoney::query()->whereIn('key', array_map(fn (PayWay $w): string => Uuid::uuid5($key, $w->value)->toString(), self::WAYS))->exists() || throw new Refusal('Nothing is open on this bill, or no deposit is left.');
            $done === 0 || $this->desk->say('admission.to_bill', $of, $me, ['amount' => Money::text($done, $country->sign), 'number' => (string) $to->number]);

            return $done;
        });
    }

    /** @return array<string, int> What the hospital holds, by the way it came. Only what is above zero */
    public static function held(string $admission): array
    {
        return StayMoney::query()->where('admission_id', $admission)->orderBy('number')->get()->toBase()->groupBy(fn (StayMoney $m): string => $m->way->value)->map(fn ($of): int => (int) $of->sum('amount_cents'))->filter(fn (int $c): bool => $c > 0)->all();
    }

    /** @return list<array{id: string, number: int, open: int}> Bills of this person that are still open */
    public function bills(string $patient): array
    {
        return array_values(Bill::query()->with(['creditNote', 'payments'])->where('patient_id', $patient)->whereNull('corrects_id')->orderByDesc('number')->limit(40)->get()
            ->map(fn (Bill $b): array => ['id' => $b->id, 'number' => $b->number, 'open' => $b->open() + Refunds::coming($b->id)])->filter(fn (array $b): bool => $b['open'] > 0)->all());
    }

    /** Cash lies in an own drawer, and only who makes bills has one to count. */
    private function mayTouch(PayWay $way, StaffMember $me): void
    {
        in_array($way, self::WAYS, true) || throw new Refusal('Choose cash, card or bank transfer.');
        $way !== PayWay::Cash || $me->may(Ability::MakeBills) || throw new Refusal('Cash goes into a drawer, and you have none. Ask reception to take it.');
    }

    private function write(Admission $of, PayWay $way, int $cents, ?string $payment, ?string $drawer, ?string $note, string $key, Country $country, StaffMember $me): void
    {
        StayMoney::create(['admission_id' => $of->id, 'number' => StayMoney::next(), 'way' => $way, 'amount_cents' => $cents, 'payment_id' => $payment, 'drawer_id' => $drawer, 'note' => $note, 'day' => $country->today()->toDateString(), 'made_by' => $me->id, 'key' => $key]);
    }
}
