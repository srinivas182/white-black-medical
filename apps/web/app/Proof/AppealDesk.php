<?php

declare(strict_types=1);

namespace App\Proof;

use App\Activity\ActivityLog;
use App\Bills\BillLine;
use App\Bills\BillSettings;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Claims\BenefitCheck;
use App\Claims\Claim;
use App\Claims\ClaimAnswer;
use App\Claims\ClaimAnswers;
use App\Claims\ClaimCheck;
use App\Claims\ClaimNumbers;
use App\Claims\ClaimRules;
use App\Country\Country;
use App\Exchange\ExchangeRules;
use App\Look\Looks;
use App\Refusal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Asks again when a medical aid pays too little. We only put sentences together that the claim itself proves. A person reads and signs. */
final readonly class AppealDesk
{
    /** States in which a letter still needs somebody. */
    public const array OPEN = ['draft', 'signed', 'given'];

    public function __construct(private ProofRules $rules, private ProofDesk $desk, private ClaimAnswers $answers, private ClaimRules $claims, private ClaimNumbers $numbers, private ExchangeRules $private, private ActivityLog $log, private Looks $looks) {}

    /**
     * Each sentence that can stand in the letter, with the facts of this claim. Null words: the claim does not prove it.
     *
     * @return list<array{key: string, title: string, words: ?string, not: string}>
     */
    public function sentences(Claim $claim, ClaimAnswer $answer, Centre $centre): array
    {
        $sent = $claim->given['on'] ?? null;
        $days = $sent === null ? 0 : (int) Carbon::parse($sent)->diffInDays(Carbon::parse($answer->day));
        $check = BenefitCheck::query()->whereIn('patient_id', [$claim->patient_id, ClaimCheck::patients(collect([$claim]))[$claim->patient_id]->id])->where('active', 'yes')->whereBetween('day', [Carbon::parse($claim->day)->subDays($this->claims->checkDays)->toDateString(), $claim->day])->latest('id')->first();
        $reports = ClaimProof::query()->where(['kind' => 'report', 'state' => 'ready'])->whereIn('ask_id', ClaimAsk::query()->where(['claim_id' => $claim->id, 'state' => 'given', 'agreed' => 'yes'])->select('id'))->latest('done_at')->latest('id')->get();
        $given = $reports->isEmpty() ? null : ClaimAsk::query()->find($reports->firstOrFail()->ask_id)?->given_on;
        $auth = $claim->extra['auth'] ?? '';
        $reference = $check->words['reference'] ?? '';
        $facts = [
            'late' => $days > $this->rules->number('firstDays') && $sent !== null ? ['sent' => $this->day($sent), 'answered' => $this->day($answer->day), 'days' => (string) $days] : null,
            'yes' => $auth === '' ? null : ['auth' => $auth],
            'member' => $check === null ? null : ['day' => $this->day($check->day), 'reference' => $reference === '' ? '' : "Your reference is {$reference}."],
            'minimum' => $reports->contains(fn (ClaimProof $p): bool => ($p->body['minimum'] ?? false) === true) ? [] : null,
            'report' => $given === null ? null : ['day' => $this->day($given)],
            'codes' => $claim->confirmed_at === null ? null : ['day' => $claim->confirmed_at->copy()->setTimezone(Country::of($centre->country)->timezone)->format('j F Y')],
        ];

        return array_values(array_map(fn (array $l): array => ['key' => $l['key'], 'title' => $l['title'], 'not' => $l['not'], 'words' => $facts[$l['key']] === null ? null : trim(strtr($l['words'], array_combine(array_map(fn (string $k): string => '{'.$k.'}', array_keys($facts[$l['key']])), array_values($facts[$l['key']]))))],
            array_filter($this->rules->letter, fn (array $l): bool => $l['country'] === null || $l['country'] === $centre->country)));
    }

    /** @return ?int 1: to the medical aid. 2: to the council. Null: nothing to ask again now */
    public function step(Claim $claim, ?ClaimAnswer $answer, Centre $centre): ?int
    {
        if ($claim->state !== 'given' || $answer === null || ! in_array($answer->kind, ['less', 'none'], true) || $answer->confirmed_at === null || $claim->bill->open() <= 0) {
            return null;
        }

        $last = ClaimAppeal::query()->where('claim_id', $claim->id)->whereNot('state', 'off')->latest()->latest('id')->first();

        return match (true) {
            $last === null => 1,
            in_array($last->state, self::OPEN, true) || $last->step === 2 => null,
            default => isset($this->rules->council[$centre->country]) ? 2 : null,
        };
    }

    /** @param  list<string>  $keys */
    public function write(string $claimId, array $keys, string $own, Centre $centre, StaffMember $me): ClaimAppeal
    {
        $this->private->staysHere($own) && throw new Refusal('These words tell something very private. The person who treated writes that into a report.');

        return DB::transaction(function () use ($claimId, $keys, $own, $centre, $me): ClaimAppeal {
            $claim = $this->desk->claim($claimId);
            $answer = ClaimAnswer::query()->find($claim->answer_id);
            $draft = ClaimAppeal::query()->where(['claim_id' => $claim->id, 'state' => 'draft'])->first();
            $step = $draft->step ?? $this->step($claim, $answer, $centre) ?? throw new Refusal('There is nothing to ask again now. First read their answer, and write down what came.');
            $answer ?? throw new Refusal('There is no answer of the medical aid.');
            $parts = array_values(array_map(fn (array $s): array => ['key' => $s['key'], 'words' => (string) $s['words']], array_filter($this->sentences($claim, $answer, $centre), fn (array $s): bool => $s['words'] !== null && in_array($s['key'], $keys, true))));
            $parts === [] && $own === '' && throw new Refusal('Say why they should look again.');
            $scheme = (string) ($claim->bill->details['medicalAid']['scheme'] ?? '');
            $body = ['to' => $step === 2 ? $this->rules->council[$centre->country]['name'] : $scheme, 'scheme' => $scheme, 'reason' => $this->reason($answer), 'parts' => [...($step === 2 ? [['key' => 'before', 'words' => $this->before($claim, $centre)]] : []), ...$parts], 'own' => $own, 'head' => $this->head($claim, $answer, $centre), 'signer' => ''];
            $draft === null ? $draft = ClaimAppeal::create(['claim_id' => $claim->id, 'answer_id' => $answer->id, 'step' => $step, 'state' => 'draft', 'cents' => $claim->bill->open(), 'body' => $body, 'made_by' => $me->id])
                : $draft->update(['answer_id' => $answer->id, 'cents' => $claim->bill->open(), 'body' => $body, 'made_by' => $me->id]);

            return $draft;
        });
    }

    /** The letter that was read is the letter that is signed. */
    public function sign(string $id, string $seen, StaffMember $me): string
    {
        return $this->at($id, ['draft'], function (ClaimAppeal $a, Claim $claim) use ($seen, $me): void {
            hash_equals($this->fingerprint($a), $seen) || throw new Refusal('Somebody has changed the letter. Read it again.');
            $a->cents === $claim->bill->open() || throw new Refusal('The open amount has changed. Write the letter again.');
            $a->update(['state' => 'signed', 'signed_by' => $me->id, 'signed_at' => now(), 'body' => [...$a->body, 'signer' => $me->name]]);
            $this->desk->line($claim, 'Signed the letter that asks again', $me->name);
            $this->log->centre($me, 'appeal.signed', ['number' => (string) $claim->bill->number], patientId: $claim->patient_id);
        });
    }

    public function given(string $id, string $way, string $on, Centre $centre, StaffMember $me): string
    {
        return $this->at($id, ['signed'], function (ClaimAppeal $a, Claim $claim) use ($way, $on, $centre, $me): void {
            ($on > $this->desk->today($centre) || $on < $a->signed_at?->copy()->setTimezone(Country::of($centre->country)->timezone)->toDateString()) && throw new Refusal('Choose a day between the signature and today.');
            $this->leaves($a, $claim, $way, $on, $me);
        });
    }

    /** Inside a transaction. */
    public function leaves(ClaimAppeal $a, Claim $claim, string $way, string $on, StaffMember $me): void
    {
        $a->update(['state' => 'given', 'given_way' => $way, 'given_on' => $on]);
        $this->desk->line($claim, "Asked {$a->body['to']} to look again", $me->name);
        $this->log->centre($me, 'appeal.given', ['number' => (string) $claim->bill->number], patientId: $claim->patient_id);
    }

    /** What came of it. Money is only a promise until somebody has seen it in the account. */
    public function result(string $id, ?int $cents, string $words, string $on, Centre $centre, StaffMember $me): string
    {
        return $this->at($id, ['given'], function (ClaimAppeal $a, Claim $claim) use ($cents, $words, $on, $centre, $me): void {
            ($on > $this->desk->today($centre) || $on < $a->given_on) && throw new Refusal('Choose a day between the letter and today.');

            if ($cents === null) {
                Carbon::parse((string) $a->given_on)->addDays($this->rules->number('answerDays'))->toDateString() > $this->desk->today($centre) && throw new Refusal("They have {$this->rules->number('answerDays')} days. Wait, or call them.");
                $a->update(['state' => 'silent', 'result_on' => $on, 'won_cents' => 0]);
                $this->desk->line($claim, 'No answer to the letter', $me->name);

                return;
            }

            $open = $claim->bill->open();
            $cents > $open && throw new Refusal('This is more than what is open on the bill.');
            $key = (string) str()->uuid();
            $this->answers->byHand($claim->id, ['number' => '', 'day' => $on, 'reference' => '', 'needs' => false, 'words' => $words, 'lines' => $this->spread($claim, $cents, $words)], $key, $centre, $me);
            $a->update(['state' => $cents === 0 ? 'lost' : ($cents >= $a->cents ? 'won' : 'part'), 'result_on' => $on, 'won_cents' => $cents, 'result_id' => ClaimAnswer::query()->where('key', $key)->sole()->id]);
            $this->log->centre($me, 'appeal.result', ['number' => (string) $claim->bill->number], patientId: $claim->patient_id);
        });
    }

    public function drop(string $id, StaffMember $me): string
    {
        return $this->at($id, ['draft', 'signed'], function (ClaimAppeal $a, Claim $claim) use ($me): void {
            $a->update(['state' => 'off']);
            $this->desk->line($claim, 'The letter is not sent', $me->name);
        });
    }

    public function fingerprint(ClaimAppeal $a): string
    {
        return hash('sha256', json_encode([$a->id, $a->cents, $a->body], JSON_THROW_ON_ERROR));
    }

    /** The first reason, in the words of the medical aid. */
    public function reason(ClaimAnswer $a): string
    {
        return $a->body['words'] !== '' ? $a->body['words'] : (string) (collect($a->body['lines'])->first(fn (array $l): bool => $l['words'] !== '')['words'] ?? '');
    }

    /** @return array<string, mixed> */
    private function head(Claim $claim, ClaimAnswer $answer, Centre $centre): array
    {
        $d = $claim->bill->details;

        return [
            'centre' => $this->looks->of($centre)->name(), 'address' => BillSettings::current()->address, 'practice' => $this->numbers->of([])['centre'], 'patient' => (string) $d['patient'], 'member' => (string) ($d['medicalAid']['member'] ?? ''), 'dependant' => (string) ($d['medicalAid']['dependant'] ?? ''),
            'bill' => $claim->bill->number, 'day' => $claim->day, 'total' => $claim->bill->total_cents, 'answered' => $answer->day, 'reference' => $answer->body['reference'], 'lines' => array_values($claim->bill->lines->map(fn (BillLine $l): array => ['name' => $l->name, 'cents' => $l->amount_cents])->all()),
        ];
    }

    private function before(Claim $claim, Centre $centre): string
    {
        $a = ClaimAppeal::query()->where(['claim_id' => $claim->id, 'step' => 1])->whereNot('state', 'off')->latest()->latest('id')->firstOrFail();
        $result = match ($a->state) {
            'silent' => 'It has not answered.', 'part' => 'It paid only a part of what we asked for.', default => 'It said no again.',
        };

        return strtr($this->rules->council[$centre->country]['words'], ['{day}' => $this->day((string) $a->given_on), '{result}' => $result]);
    }

    /**
     * The money goes to the lines that got too little, from the top.
     *
     * @return list<array{cents: int, code: string, words: string}>
     */
    private function spread(Claim $claim, int $cents, string $words): array
    {
        $had = [];

        foreach (ClaimAnswer::query()->where('claim_id', $claim->id)->get() as $a) {
            foreach ($a->body['lines'] as $i => $l) {
                $had[$i] = ($had[$i] ?? 0) + $l['cents'];
            }
        }

        $lines = [];

        foreach ($claim->bill->lines as $i => $l) {
            $now = min($cents, max(0, $l->amount_cents - ($had[$i] ?? 0)));
            $cents -= $now;
            $lines[] = ['cents' => $now, 'code' => '', 'words' => $words];
        }

        // They paid less before than they said: the rest stands on the first line.
        if ($cents > 0 && $lines !== []) {
            $lines[0]['cents'] += $cents;
        }

        return $lines;
    }

    private function day(string $day): string
    {
        return Carbon::parse($day)->format('j F Y');
    }

    /**
     * @param  list<string>  $states
     * @param  callable(ClaimAppeal, Claim): void  $work
     */
    private function at(string $id, array $states, callable $work): string
    {
        return DB::transaction(function () use ($id, $states, $work): string {
            $claimId = ClaimAppeal::query()->findOrFail($id)->claim_id;
            $claim = $this->desk->claim($claimId);
            $a = ClaimAppeal::query()->lockForUpdate()->findOrFail($id);
            in_array($a->state, $states, true) || throw new Refusal('This letter is at another step now. Look at the page again.');
            $work($a, $claim);

            return $claimId;
        });
    }
}
