<?php

declare(strict_types=1);

namespace App\Claims;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Bills\Bill;
use App\Bills\BillLine;
use App\Bills\CashDesk;
use App\Bills\Payment;
use App\Bills\PayWay;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\ClaimStart\Tries;
use App\Country\Country;
use App\Look\Looks;
use App\Messages\Messenger;
use App\Prices\Money;
use App\Refusal;
use App\Updates\Updates;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Reads what medical aids answer. An answer is only words: a person looks if the money is there, and writes it down.
 * Nothing is booked, and no patient is asked for money, by an answer alone.
 *
 * @phpstan-import-type Outcome from \App\Connections\ClaimService
 */
final readonly class ClaimAnswers
{
    public const string UPDATE = 'claims-answers';

    public function __construct(private ClaimRules $rules, private ClaimDesk $desk, private CashDesk $cash, private Updates $updates, private ActivityLog $log, private Messenger $messenger, private Looks $looks, private LastDays $days, private Tries $tries) {}

    public function on(Centre $centre): bool
    {
        return $this->desk->on($centre) && $this->updates->has(self::UPDATE, $centre);
    }

    /** @param  Outcome  $said */
    public function fromLink(string $id, array $said, string $key, Centre $centre): bool
    {
        return $this->write($id, $said, 'link', $key, $centre, null);
    }

    /**
     * Typed from the statement of the medical aid.
     *
     * @param  Outcome  $said
     */
    public function byHand(string $id, array $said, string $key, Centre $centre, StaffMember $me): void
    {
        $said['day'] > Country::of($centre->country)->today()->toDateString() && throw new Refusal('This day has not come yet.');
        $this->write($id, $said, 'hand', $key, $centre, $me);
    }

    /** Somebody has read it, and seen the money in the account of the centre. What came can differ from what was said. */
    public function book(string $id, string $answerId, int $cents, Centre $centre, StaffMember $me): void
    {
        DB::transaction(function () use ($id, $answerId, $cents, $centre, $me): void {
            [$claim, $answer] = $this->current($id);
            // Tapped twice, or two people at once.
            $answer->id === $answerId || throw new Refusal('A newer answer has come. Read it first.');
            $answer->confirmed_at === null || throw new Refusal('This answer is written down already.');
            $payment = $cents === 0 ? null : $this->cash->receive(Bill::query()->findOrFail($claim->bill_id), PayWay::MedicalAid, $cents, $answer->id, Country::of($centre->country), $me);
            $answer->update(['confirmed_by' => $me->id, 'confirmed_at' => now(), 'payment_id' => $payment?->id]);
            $this->line($claim, $cents === 0 ? 'Read: the medical aid pays nothing now' : Money::text($cents).' of the medical aid is in the account'.($cents === $answer->cents ? '' : ', the answer said '.Money::text($answer->cents)), $me->name);
            $this->log->centre($me, 'claim.booked', ['number' => (string) $claim->bill->number], patientId: $claim->patient_id);
        });
    }

    /** The medical aid wanted to know more, and got it. The days for its answer begin again. */
    public function more(string $id, string $words, Centre $centre, StaffMember $me): void
    {
        DB::transaction(function () use ($id, $words, $centre, $me): void {
            [$claim, $answer] = $this->current($id);
            $answer->kind === 'needs' || throw new Refusal('The medical aid has not asked for more.');
            $answer->update(['confirmed_by' => $me->id, 'confirmed_at' => now()]);
            $claim->update(['answer_id' => null, 'answer_kind' => null, 'given' => [...($claim->given ?? ['way' => 'site', 'reference' => '', 'by' => $me->name]), 'on' => Country::of($centre->country)->today()->toDateString()]]);
            $this->line($claim, "Sent what they asked for: {$words}", $me->name);
        });
    }

    /** One message in the morning to who works with claims, on the days when a claim comes close to its last day. */
    public function warn(Centre $centre): bool
    {
        if (! $this->on($centre)) {
            return false;
        }

        $today = Country::of($centre->country)->today()->toDateString();
        $rows = $this->days->rows($centre);

        foreach ($this->rules->answers['warnDays'] as $days) {
            // The medical aid's own last day is no work of ours.
            $many = count(array_filter($rows, fn (array $r): bool => $r['kind'] !== 'wait' && $r['days'] >= 0 && $r['days'] <= $days));

            if (array_filter($rows, fn (array $r): bool => $r['kind'] !== 'wait' && $r['days'] === $days) === [] || ! Cache::add("claims-last:{$centre->id}:{$today}", true, 86_400)) {
                continue;
            }

            foreach (StaffMember::query()->where('status', 'active')->get()->filter(fn (StaffMember $m): bool => in_array('billing-and-claims', $m->roles, true) && $m->may(Ability::WorkClaims)) as $clerk) {
                $this->messenger->toStaff('claims_last', ['centre' => $this->looks->of($centre)->messageName(), 'count' => (string) $many, 'days' => (string) $days, 'link' => route('centre.claims.answers')], $clerk->phone);
            }

            return true;
        }

        return false;
    }

    /** @param  Outcome  $said */
    private function write(string $id, array $said, string $way, string $key, Centre $centre, ?StaffMember $me): bool
    {
        return DB::transaction(function () use ($id, $said, $way, $key, $me): bool {
            $claim = Claim::query()->with(['bill.lines', 'bill.payments', 'bill.creditNote'])->lockForUpdate()->findOrFail($id);

            if (ClaimAnswer::query()->where('key', $key)->exists()) {
                return false;
            }

            if ($claim->state !== 'given') {
                return $me === null ? false : throw new Refusal('This claim was not sent, or it is open again. Write the answer down after you sent it.');
            }

            $before = ClaimAnswer::query()->find($claim->answer_id);
            $before !== null && $before->confirmed_at === null && $before->cents > 0 && $me !== null && throw new Refusal('First write down the money of the answer before.');
            $lines = array_values($claim->bill->lines->map(fn (BillLine $l, int $i): array => ['name' => $l->name, 'asked' => $l->amount_cents, 'cents' => max(0, $said['lines'][$i]['cents'] ?? 0), 'code' => mb_substr($said['lines'][$i]['code'] ?? '', 0, 20), 'words' => mb_substr($said['lines'][$i]['words'] ?? '', 0, 300)])->all());
            $cents = array_sum(array_column($lines, 'cents'));
            $paid = (int) $claim->bill->payments->filter(fn (Payment $p): bool => $p->way === PayWay::MedicalAid)->sum('amount_cents');
            $kind = match (true) {
                $said['needs'] => 'needs', $paid + $cents >= $claim->bill->total_cents => 'paid', $cents > 0 => 'less', default => 'none',
            };
            $answer = ClaimAnswer::create(['claim_id' => $claim->id, 'key' => $key, 'way' => $way, 'kind' => $kind, 'day' => $said['day'], 'until' => $kind === 'paid' ? null : Carbon::parse($said['day'])->addDays($this->rules->fixDays)->toDateString(), 'cents' => $cents, 'body' => ['reference' => $said['reference'], 'words' => $said['words'], 'lines' => $lines], 'made_by' => $me?->id]);
            $this->tries->ends($claim, $kind, $said['words'] !== '' ? $said['words'] : (string) (collect($lines)->first(fn (array $l): bool => $l['words'] !== '')['words'] ?? ''));
            $claim->update(['answer_id' => $answer->id, 'answer_kind' => $kind]);
            $this->line($claim, "Answer: {$this->rules->answers['kinds'][$kind]['title']}".($kind === 'less' ? ', '.Money::text($cents).' of '.Money::text($claim->bill->total_cents) : ''), $me->name ?? 'The medical aid');
            $me === null || $this->log->centre($me, 'claim.answer', ['number' => (string) $claim->bill->number], patientId: $claim->patient_id);

            return true;
        });
    }

    /** @return array{Claim, ClaimAnswer} */
    private function current(string $id): array
    {
        $claim = Claim::query()->with('bill')->lockForUpdate()->findOrFail($id);
        $answer = $claim->state !== 'given' ? null : ClaimAnswer::query()->find($claim->answer_id);

        return [$claim, $answer ?? throw new Refusal('There is no answer of the medical aid that waits for you.')];
    }

    private function line(Claim $claim, string $words, string $actor): void
    {
        ClaimLine::create(['claim_id' => $claim->id, 'words' => $words, 'actor' => $actor]);
    }
}
