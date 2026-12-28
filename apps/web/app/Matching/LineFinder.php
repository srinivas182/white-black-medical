<?php

declare(strict_types=1);

namespace App\Matching;

use App\Bills\Bill;
use App\Bills\Payment;
use App\Bills\PayWay;
use App\Claims\Claim;
use App\Claims\ClaimAnswer;
use App\Finance\Matcher;
use App\Prices\Money;
use App\Prices\Payer;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Which bill does a line of a medical aid pay? Sure means: our number and something else agree, and nothing speaks against it.
 * Every answer says why, in words that a person can check.
 *
 * @phpstan-type Found array{bill: ?Bill, claim: ?Claim, there: ?string, sure: bool, why: list<string>, but: list<string>}
 */
final readonly class LineFinder
{
    /**
     * @param  Collection<int, RemitLine>  $lines
     * @return array<string, Found>
     */
    public function find(Remit $remit, Collection $lines): array
    {
        $numbers = $lines->mapWithKeys(fn (RemitLine $l): array => [$l->id => self::number($l->said['ours'])]);
        $days = array_values(array_unique(array_filter($lines->map(fn (RemitLine $l): ?string => $l->said['day'])->all())));
        $with = ['payments', 'creditNote', 'lines'];
        $byNumber = Bill::query()->with($with)->whereNull('corrects_id')->whereIn('number', $numbers->filter()->unique()->values()->all())->get()->keyBy('number');
        $lost = $lines->filter(fn (RemitLine $l): bool => ! $byNumber->has((int) $numbers[$l->id]));
        $byDay = $lost->isEmpty() || $days === [] ? collect() : Bill::query()->with($with)->whereNull('corrects_id')->where('payer', Payer::MedicalAid)->whereIn('day', $days)->limit(3000)->get()->groupBy('day');
        $bills = $byNumber->values()->concat($byDay->flatten(1))->unique('id');
        $claims = Claim::query()->whereIn('bill_id', $bills->pluck('id')->all())->whereNot('state', 'gone')->get()->keyBy('bill_id');
        $answers = ClaimAnswer::query()->whereKey($claims->pluck('answer_id')->filter()->all())->get()->keyBy('id');
        $free = Payment::query()->whereIn('bill_id', $bills->pluck('id')->all())->where('way', PayWay::MedicalAid)->whereNotIn('id', Matcher::seen())->whereNull('undoes_id')->whereNotIn('id', Payment::query()->whereNotNull('undoes_id')->select('undoes_id'))->get()->toBase()->groupBy('bill_id');
        $found = [];

        foreach ($lines as $l) {
            $bill = $byNumber->get((int) $numbers[$l->id]);
            $byHand = $bill === null;

            if ($bill === null) {
                // No number of ours. Member, day and amount together, and only one bill.
                $fit = ($byDay->get((string) $l->said['day']) ?? collect())->filter(fn (Bill $b): bool => self::member($l->said['member']) !== '' && self::member($l->said['member']) === self::member((string) ($b->details['medicalAid']['member'] ?? '')) && ($l->asked === null || $l->asked === $b->total_cents));
                $bill = $fit->count() === 1 && $l->asked !== null ? $fit->first() : null;
            }

            $found[$l->id] = $this->judge($remit, $l, $bill, $byHand, $claims, $answers, $free);
        }

        return self::onceOnly($found);
    }

    /**
     * The same for a bill that a person chose.
     *
     * @return Found
     */
    public function one(Remit $remit, RemitLine $l, Bill $bill): array
    {
        $claims = Claim::query()->where('bill_id', $bill->id)->whereNot('state', 'gone')->get()->keyBy('bill_id');
        $free = Payment::query()->where('bill_id', $bill->id)->where('way', PayWay::MedicalAid)->whereNotIn('id', Matcher::seen())->whereNull('undoes_id')->whereNotIn('id', Payment::query()->whereNotNull('undoes_id')->select('undoes_id'))->get()->toBase()->groupBy('bill_id');

        return $this->judge($remit, $l, $bill, false, $claims, ClaimAnswer::query()->whereKey($claims->pluck('answer_id')->filter()->all())->get()->keyBy('id'), $free);
    }

    public static function number(string $said): ?int
    {
        // "INV 001023/1" is bill 1023. A longer number belongs to somebody else.
        return preg_match('/(?<!\d)0*(\d{1,9})(?!\d)/', $said, $m) === 1 ? (int) $m[1] : null;
    }

    private static function member(string $said): string
    {
        return ltrim((string) preg_replace('/[^0-9A-Z]/', '', mb_strtoupper($said)), '0');
    }

    /**
     * @param  Collection<array-key, Claim>  $claims
     * @param  Collection<array-key, ClaimAnswer>  $answers
     * @param  Collection<array-key, Collection<int, Payment>>  $free
     * @return Found
     */
    private function judge(Remit $remit, RemitLine $l, ?Bill $bill, bool $noNumber, Collection $claims, Collection $answers, Collection $free): array
    {
        if ($bill === null) {
            return ['bill' => null, 'claim' => null, 'there' => null, 'sure' => false, 'why' => [], 'but' => [$l->said['ours'] === '' ? 'There is no number of ours, and no single bill fits.' : 'We have no bill with this number.']];
        }

        $claim = $claims->get($bill->id);
        $aid = $bill->details['medicalAid'] ?? null;
        $day = fn (string $d): string => Carbon::parse($d)->format('j M');
        // A number that we do not have speaks against it, even when all the rest fits.
        [$why, $but] = [$noNumber ? [] : ["Bill {$bill->number}"], $noNumber && self::number($l->said['ours']) !== null ? ['We have no bill with this number.'] : []];
        $say = function (bool $fits, string $yes, string $no) use (&$why, &$but): void {
            $fits ? $why[] = $yes : $but[] = $no;
        };
        $say($bill->payer === Payer::MedicalAid && Matcher::named(mb_strtolower($remit->scheme), (string) ($aid['scheme'] ?? '')), (string) ($aid['scheme'] ?? ''), $bill->payer === Payer::MedicalAid ? 'The bill is for '.(string) ($aid['scheme'] ?? 'another medical aid').'.' : 'The patient pays this bill, not a medical aid.');
        $l->said['day'] === null || $say(in_array($l->said['day'], [$bill->day, $claim?->day], true), 'the same day', "They write {$day($l->said['day'])}, the bill is of {$day($bill->day)}.");
        $l->asked === null || $say($l->asked === $bill->total_cents, 'the same amount', 'They write '.Money::text($l->asked).', the bill is '.Money::text($bill->total_cents).'.');
        self::member($l->said['member']) === '' || $say(self::member($l->said['member']) === self::member((string) ($aid['member'] ?? '')), 'the same member', 'The number of the member is another one.');
        $agree = count($why) - ($noNumber ? 1 : 2);

        // Somebody has typed this money already. Then only the bank was missing.
        $same = ($free->get($bill->id) ?? collect())->filter(fn (Payment $p): bool => $p->amount_cents === $l->cents && $l->cents > 0);
        $there = $same->count() === 1 ? $same->first()?->id : null;
        $answer = $claim === null ? null : $answers->get((string) $claim->answer_id);

        match (true) {
            $l->cents < 0 => $but[] = 'They took money back. Look why, before you write it down.',
            $there !== null => $why[] = 'this money is written down already',
            $l->cents > $bill->open() => $but[] = $bill->open() <= 0 ? 'Nothing is open on this bill.' : 'Only '.Money::text($bill->open()).' is open on this bill.',
            $claim !== null && $claim->state !== 'given' => $but[] = 'The claim is not marked as sent.',
            $answer !== null && $answer->confirmed_at === null && $answer->cents !== $l->cents => $but[] = 'Their answer said '.Money::text($answer->cents).'.',
            default => null,
        };

        return ['bill' => $bill, 'claim' => $claim, 'there' => $there, 'sure' => $but === [] && $agree >= ($noNumber ? 3 : 1), 'why' => array_values(array_filter($why)), 'but' => $but];
    }

    /**
     * Two lines for one bill: a person looks.
     *
     * @param  array<string, Found>  $found
     * @return array<string, Found>
     */
    private static function onceOnly(array $found): array
    {
        $times = array_count_values(array_filter(array_map(fn (array $f): string => $f['bill']->id ?? '', $found)));

        return array_map(fn (array $f): array => $f['bill'] !== null && $times[$f['bill']->id] > 1 ? [...$f, 'sure' => false, 'but' => [...$f['but'], 'Two lines are for this bill.']] : $f, $found);
    }
}
