<?php

declare(strict_types=1);

namespace App\OwnPart;

use App\Activity\ActivityLog;
use App\AfterCare\CareFirst;
use App\Bills\Bill;
use App\Bills\Payment;
use App\Bills\PayWay;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Claims\Claim;
use App\Claims\ClaimCheck;
use App\Claims\ClaimDesk;
use App\Claims\ClaimPerson;
use App\Prices\Payer;
use App\Refusal;
use App\Tenancy\CentreContext;
use App\Updates\Updates;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * How much of a bill the patient pays now. While a claim is with the medical aid that is nothing, until the desk says how much.
 * Every place that asks a patient for money asks here: the link, the message, the account and the desk.
 *
 * @phpstan-type Share array{due: int, state: string, part: ?OwnPart, claim: ?Claim, aid: int}
 */
final readonly class OwnMoney
{
    public const string UPDATE = 'patient-money';

    public function __construct(private OwnPartRules $rules, private ClaimDesk $claims, private Updates $updates, private CentreContext $context, private ActivityLog $log, private CareFirst $first) {}

    public function on(Centre $centre): bool
    {
        return $this->updates->has(self::UPDATE, $centre);
    }

    public function due(Bill $bill): int
    {
        return $this->shares(collect([$bill]))[$bill->id]['due'];
    }

    /**
     * @param  Collection<int, Bill>  $bills  With payments and credit note
     * @return array<string, Share>
     */
    public function shares(Collection $bills): array
    {
        $centre = Centre::query()->findOrFail($this->context->requireCentreId());
        $aid = $this->on($centre) && $this->claims->on($centre) ? $bills->filter(fn (Bill $b): bool => $b->payer === Payer::MedicalAid && $b->corrects_id === null) : collect();
        $claims = $aid->isEmpty() ? collect() : Claim::query()->whereIn('bill_id', $aid->pluck('id')->all())->whereNotIn('state', ['gone'])->get()->keyBy('bill_id');
        $parts = $aid->isEmpty() ? collect() : OwnPart::query()->whereIn('bill_id', $aid->pluck('id')->all())->whereNull('gone_at')->get()->keyBy('bill_id');
        $agreed = $claims->isEmpty() ? collect() : ClaimPerson::query()->whereIn('patient_id', array_map(fn ($p): string => $p->id, ClaimCheck::patients($claims->values())))->get()->keyBy('patient_id');
        $files = $claims->isEmpty() ? [] : ClaimCheck::patients($claims->values());
        $out = [];

        foreach ($bills as $b) {
            $claim = $claims->get($b->id);
            $said = $claim === null ? null : $agreed->get($files[$claim->patient_id]->id)?->agreed;
            $out[$b->id] = $this->share($b, $claim, $parts->get($b->id), $said);
        }

        return $out;
    }

    /** @return Share */
    private function share(Bill $b, ?Claim $claim, ?OwnPart $part, ?bool $agreed): array
    {
        $open = $b->open();
        $aid = (int) $b->payments->filter(fn (Payment $p): bool => $p->way === PayWay::MedicalAid)->sum('amount_cents');
        $all = ['part' => $part, 'claim' => $claim, 'aid' => $aid];

        if ($open <= 0) {
            return ['due' => 0, 'state' => $open < 0 ? 'give_back' : ($b->state() === 'cancelled' ? 'cancelled' : 'paid'), ...$all];
        }

        // Without a claim the patient pays, and may ask the medical aid for it.
        if ($claim === null || $claim->state === 'closed') {
            return ['due' => $open, 'state' => $claim === null ? 'pay' : 'self', ...$all];
        }

        if ($part !== null) {
            $due = max(0, min($open, $part->amount_cents - $this->byPatient($b)));

            return ['due' => $due, 'state' => $due > 0 ? 'own' : 'done', ...$all];
        }

        return ['due' => 0, 'state' => match (true) {
            $aid > 0 => 'rest', in_array($claim->answer_kind, ['paid', 'less', 'none'], true) => 'answer', $claim->state === 'given' => 'with', $claim->state === 'going' => 'way', $claim->state === 'ready' => 'prepare',
            $agreed === false => 'no', $agreed === null => 'yes', $claim->back_until !== null => 'back', default => 'prepare',
        }, ...$all];
    }

    /** The desk says what the patient pays of this bill. It counts at once, and the old amount stays in the history. */
    public function set(string $billId, int $cents, string $why, string $words, bool $looked, StaffMember $me): void
    {
        DB::transaction(function () use ($billId, $cents, $why, $words, $looked, $me): void {
            $this->oneAtATime($billId);
            $bill = Bill::query()->with(['payments', 'creditNote'])->findOrFail($billId);
            $this->first->stop($bill->patient_id);
            $share = $this->shares(collect([$bill]))[$bill->id];
            ($share['claim'] === null || $share['claim']->state === 'closed') && throw new Refusal('There is no claim for this bill, so the patient pays all of it.');
            $bill->open() <= 0 && throw new Refusal('Nothing is open on this bill.');
            $most = $bill->open() + $this->byPatient($bill);
            ($cents < 1 || $cents > $most) && throw ValidationException::withMessages(['amount' => 'Type an amount up to what the medical aid has not paid.']);
            // Some illnesses and every emergency have to be paid in full by the medical aid.
            $looked || throw ValidationException::withMessages(['looked' => 'Think of this first. The patient may owe nothing.']);
            OwnPart::query()->where('bill_id', $bill->id)->whereNull('gone_at')->update(['gone_at' => now()]);
            OwnPart::create(['bill_id' => $bill->id, 'amount_cents' => $cents, 'why' => $why, 'words' => $words === '' ? null : $words, 'set_by' => $me->id]);
            $this->log->centre($me, 'bill.own', ['number' => (string) $bill->number], patientId: $bill->patient_id);
        });
    }

    public function takeBack(string $billId, StaffMember $me): void
    {
        $bill = Bill::query()->findOrFail($billId);
        OwnPart::query()->where('bill_id', $billId)->whereNull('gone_at')->update(['gone_at' => now()]) === 0 && throw new Refusal('There is no own part on this bill.');
        $this->log->centre($me, 'bill.own_gone', ['number' => (string) $bill->number], patientId: $bill->patient_id);
    }

    /** From the account of the patient. A key that is here already counts as done. */
    public function ask(Bill $bill, string $words, string $name, string $key): void
    {
        DB::transaction(function () use ($bill, $words, $name, $key): void {
            $this->oneAtATime($bill->id);

            if (BillTalk::query()->where('key', $key)->exists()) {
                return;
            }

            $sides = BillTalk::query()->where('bill_id', $bill->id)->orderByDesc('id')->limit($this->rules->mostLines)->pluck('side');
            $sides->count() >= $this->rules->mostLines && throw new Refusal('There is a lot to talk about. Please call the centre.');
            $sides->takeWhile(fn (string $s): bool => $s === 'patient')->count() >= $this->rules->mostOpen && throw new Refusal('Your questions are at the desk. Please wait for the answer, or call.');
            BillTalk::create(['bill_id' => $bill->id, 'side' => 'patient', 'words' => $words, 'name' => $name, 'key' => $key]);
        });
    }

    public function answer(string $billId, string $words, string $key, StaffMember $me): void
    {
        $bill = Bill::query()->findOrFail($billId);
        BillTalk::query()->where('bill_id', $billId)->exists() || throw new Refusal('Nobody has asked about this bill.');
        BillTalk::query()->where('key', $key)->exists() || BillTalk::create(['bill_id' => $billId, 'side' => 'centre', 'words' => $words, 'name' => $me->name, 'staff_id' => $me->id, 'key' => $key]);
        $this->log->centre($me, 'bill.answered', ['number' => (string) $bill->number], patientId: $bill->patient_id);
    }

    /** Two taps come after each other. Nobody can change a bill, so there is no row to lock. */
    private function oneAtATime(string $billId): void
    {
        DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["own-part:{$billId}"]);
    }

    /** Everything that did not come from the medical aid. Money that was undone is taken off by itself. */
    private function byPatient(Bill $b): int
    {
        return (int) $b->payments->reject(fn (Payment $p): bool => $p->way === PayWay::MedicalAid)->sum('amount_cents');
    }
}
