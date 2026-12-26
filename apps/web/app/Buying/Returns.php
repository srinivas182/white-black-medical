<?php

declare(strict_types=1);

namespace App\Buying;

use App\Centres\StaffMember;
use App\Country\Country;
use App\Identity\HqMember;
use App\Refusal;
use App\Shop\VendorLog;
use App\Shop\VendorMember;
use App\Shop\Vendors;
use Illuminate\Support\Carbon;

/** Goods that go back. The vendor gives the money back by itself. HQ is only the referee. */
final readonly class Returns
{
    public function __construct(private OrderRules $rules, private OrderTalk $talk, private Vendors $vendors) {}

    /** @param  array<string, int>  $amounts  Per line */
    public function ask(Order $order, string $reason, string $words, string $wants, array $amounts, StaffMember $by): OrderReturn
    {
        $order = Order::query()->with(['vendor', 'lines', 'returns'])->lockForUpdate()->findOrFail($order->id);
        $country = Country::of($order->vendor->country);
        $lines = [];
        $total = 0;

        foreach ($order->lines as $line) {
            $amount = $amounts[$line->id] ?? 0;

            if ($amount <= 0) {
                continue;
            }

            if ($amount > $this->left($order, $line)) {
                throw new Refusal("You have only {$this->left($order, $line)} of {$line->name} that can go back.");
            }

            $until = $this->rules->returnUntil($reason, $order, $line, $country);

            if ($until === null || $until < $country->today()->toDateString()) {
                throw new Refusal($reason === 'unopened' && $order->return_days === 0 ? 'This vendor takes nothing back that is fine.' : "The time to send back {$line->name} for this reason is over.");
            }

            $lines[] = ['line' => $line->id, 'name' => $line->name, 'amount' => $amount];
            $total += $amount * $line->price_cents;
        }

        if ($lines === []) {
            throw new Refusal('Say how many go back.');
        }

        $return = OrderReturn::create(['order_id' => $order->id, 'reason' => $reason, 'words' => $words, 'wants' => $wants, 'lines' => $lines, 'amount_cents' => $total, 'off' => $wants === 'money' && $order->pay_state === 'open', 'due_at' => $this->due($country)]);
        $this->talk->step($order, $by, 'return_asked', 'asked to send something back: '.$this->names($return));
        $this->talk->newsToVendor($order, News::SomethingComesBack);

        return $return;
    }

    public function answer(OrderReturn $return, bool $yes, string $words, VendorMember $by): void
    {
        // After a cancelled order the vendor can only say that no money came.
        [$return, $order] = $this->fresh($return, $return->reason === 'cancelled' && ! $yes ? ['agreed'] : ['asked']);
        $return->update($yes ? ['stage' => 'agreed', ...$this->comesOff($return, $order), 'how' => $words, 'due_at' => $this->due($this->country($order), 7)] : ['stage' => 'no', 'answer' => $words, 'due_at' => null]);
        $this->talk->step($order, $by, $yes ? 'return_yes' : 'return_no', ($yes ? 'said yes to sending back: ' : 'said no to sending back: ').$words);
        $this->talk->newsToCentre($order, $yes ? News::TakenBack : News::NotTakenBack);
    }

    /** The vendor has sent the money or the new goods. */
    public function settle(OrderReturn $return, VendorMember $by, ?string $creditNote = null): void
    {
        [$return, $order] = $this->fresh($return, ['agreed']);
        $return->update(['stage' => 'settled', 'credit_note' => $creditNote, 'due_at' => $this->due($this->country($order))]);
        $this->talk->step($order, $by, 'return_settled', match (true) {
            $return->off => 'took it off what is to pay', $return->wants === 'new' => 'sent new goods', default => 'gave the money back',
        }.($creditNote === null ? '' : ", credit note {$creditNote}"));
        $this->talk->newsToCentre($order, News::SolvedPleaseCheck);
    }

    public function close(OrderReturn $return, StaffMember $by): void
    {
        [$return, $order] = $this->fresh($return, ['settled', 'agreed']);
        $return->update(['stage' => 'closed', 'due_at' => null]);
        $this->talk->step($order, $by, 'return_closed', 'says it is solved');
    }

    public function withdraw(OrderReturn $return, StaffMember $by): void
    {
        [$return, $order] = $this->fresh($return, ['asked', 'no']);
        $return->update(['stage' => 'withdrawn', 'due_at' => null]);
        $this->talk->step($order, $by, 'return_withdrawn', 'keeps the goods');
    }

    public function mayAskReferee(OrderReturn $r): bool
    {
        return $r->stage === 'no' ? $r->judged_at === null : in_array($r->stage, ['asked', 'agreed', 'settled'], true) && (bool) $r->due_at?->isPast();
    }

    public function toReferee(OrderReturn $return, string $words, StaffMember $by): void
    {
        [$return, $order] = $this->fresh($return, ['asked', 'no', 'agreed', 'settled']);

        if (! $this->mayAskReferee($return)) {
            throw new Refusal('The vendor still has time to answer. You can ask HQ after that.');
        }

        $return->update(['stage' => 'referee', 'referee_words' => $words, 'due_at' => null]);
        $this->talk->step($order, $by, 'referee', "asked Black and White Medicals to decide: {$words}");
        $this->talk->newsToVendor($order, News::AskedReferee);
    }

    /** HQ decides who is right. It cannot move money. A vendor that does not follow can be closed. */
    public function judge(OrderReturn $return, bool $forCentre, string $words, HqMember $by, VendorLog $log): void
    {
        $this->vendors->notOwn($return->order->vendor, $by);
        [$return, $order] = $this->fresh($return, ['referee']);
        $return->update(['stage' => $forCentre ? 'agreed' : 'no', ...($forCentre ? $this->comesOff($return, $order) : []), 'judge' => $words, 'judged_at' => now(), 'due_at' => $forCentre ? $this->due($this->country($order)) : null]);
        $this->talk->step($order, 'Black and White Medicals', 'judged', ($forCentre ? 'decided that the vendor has to solve it: ' : 'decided that the vendor is right: ').$words);
        $log->hqOnly($by, 'order.judged', ['number' => (string) $order->number]);
        $this->talk->newsToCentre($order, News::Decided);
        $this->talk->newsToVendor($order, News::Decided);
    }

    /**
     * The centre can pay between asking and the yes. Then nothing is left to take it off, and the money has to come back.
     *
     * @return array{off: bool}
     */
    private function comesOff(OrderReturn $return, Order $order): array
    {
        return ['off' => $return->wants === 'money' && $order->pay_state === 'open'];
    }

    /** How many of a line can still go back. */
    public function left(Order $order, OrderLine $line): int
    {
        $taken = $order->returns->filter(fn (OrderReturn $r): bool => in_array($r->stage, OrderReturn::TAKEN, true) && $r->wants === 'money')->flatMap(fn (OrderReturn $r): array => $r->lines)->where('line', $line->id)->sum('amount');

        return max(0, $line->amount - (int) $taken);
    }

    private function names(OrderReturn $return): string
    {
        return implode(', ', array_map(fn (array $l): string => "{$l['amount']} × {$l['name']}", $return->lines));
    }

    /**
     * @param  list<string>  $stages
     * @return array{OrderReturn, Order}
     */
    private function fresh(OrderReturn $return, array $stages): array
    {
        $order = Order::query()->with('vendor')->lockForUpdate()->findOrFail($return->order_id);
        $return = OrderReturn::query()->lockForUpdate()->findOrFail($return->id);

        return in_array($return->stage, $stages, true) ? [$return, $order] : throw new Refusal('This has moved on. Look at it again.');
    }

    private function country(Order $order): Country
    {
        return Country::of($order->vendor->country);
    }

    private function due(Country $country, ?int $days = null): Carbon
    {
        return $this->rules->workdayEnd($days ?? $this->rules->number('refereeAfter'), $country);
    }
}
