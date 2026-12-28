<?php

declare(strict_types=1);

namespace App\Matching;

use App\Activity\ActivityLog;
use App\Bills\Bill;
use App\Bills\BillLine;
use App\Bills\CashDesk;
use App\Bills\Payment;
use App\Bills\PayWay;
use App\Bills\Sum;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Claims\Claim;
use App\Claims\ClaimAnswer;
use App\Claims\ClaimAnswers;
use App\Claims\ClaimLine;
use App\Country\Country;
use App\Finance\BankDesk;
use App\Finance\BankFileReader;
use App\Finance\BankLine;
use App\Finance\BankMatch;
use App\Finance\Matcher;
use App\Finance\Months;
use App\Prices\Money;
use App\Refusal;
use App\Tenancy\CentreContext;
use App\Updates\Updates;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * One payment of a medical aid pays many claims. Money is only written down when the bank shows it,
 * by itself when it is sure, else with one tap. The centre holds its own money: we only write down what is there.
 */
final readonly class RemitDesk
{
    public const string UPDATE = 'match-payments';

    public function __construct(private MatchRules $rules, private RemitReader $reader, private LineFinder $finder, private BankDesk $bank, private CashDesk $cash, private ClaimAnswers $answers, private Months $months, private CentreContext $context, private Updates $updates, private ActivityLog $log) {}

    public function on(Centre $centre): bool
    {
        return $this->updates->has(self::UPDATE, $centre) && $this->updates->has(Months::UPDATE, $centre);
    }

    /**
     * @param  ?string  $paidOn  When the file does not say it
     * @param  Closure(list<string>): ?array<string, int>  $known
     * @return array{added: int, known: int, ids: list<string>}
     */
    public function read(string $file, string $scheme, ?string $paidOn, Closure $known, Centre $centre, StaffMember $me): array
    {
        $rows = $this->reader->read($file, $known);
        $today = Country::of($centre->country)->today()->toDateString();
        count($rows) <= $this->rules->number('mostLines') || throw new Refusal('This file is too long. Read one payment at a time.');
        $this->months->alone();
        $groups = [];

        foreach ($rows as $r) {
            $on = $r['on'] ?? $paidOn ?? throw new NoPayDay;
            $on <= $today || throw new Refusal('There is a day in this file that is still to come. Look if it is the right file.');
            $groups["{$r['reference']}|{$on}"][] = [...$r, 'on' => $on];
        }

        [$added, $old, $ids] = [0, 0, []];

        foreach ($groups as $some) {
            [$new, $seen] = [[], []];

            foreach ($some as $r) {
                $text = mb_strtolower(implode('|', [$scheme, $r['reference'], $r['on'], $r['ours'], $r['member'], $r['day'], $r['asked'], $r['paid'], $r['words']]));
                // The same words twice in one payment are two lines.
                $seen[$text] = ($seen[$text] ?? 0) + 1;
                $new[hash_hmac('sha256', "remit:{$this->context->requireCentreId()}:{$text}|{$seen[$text]}", config()->string('app.key'))] = $r;
            }

            $there = RemitLine::query()->whereIn('mark', array_keys($new))->count();

            if ($there === count($new)) {
                $old += $there;

                continue;
            }

            $reference = BankFileReader::words($some[0]['reference']);
            $there === 0 && ($reference === '' || ! Remit::query()->where(['scheme' => $scheme, 'reference' => $reference, 'paid_on' => $some[0]['on']])->exists())
                || throw new Refusal('This payment was read before, with other lines. Look at both files, or call the medical aid.');
            $remit = Remit::create(['scheme' => $scheme, 'reference' => $reference, 'paid_on' => $some[0]['on'], 'cents' => array_sum(array_column($some, 'paid')), 'many' => count($some), 'made_by' => $me->id]);
            $n = 0;

            foreach ($new as $mark => $r) {
                RemitLine::create(['remit_id' => $remit->id, 'n' => ++$n, 'said' => ['ours' => $r['ours'], 'member' => $r['member'], 'patient' => $r['patient'], 'day' => $r['day'], 'words' => $r['words']], 'asked' => $r['asked'], 'cents' => $r['paid'], 'mark' => $mark]);
            }

            $this->note($remit, null, "Read from a file: {$n} claims, ".Money::text($remit->cents), $me);
            $added += $n;
            $ids[] = $remit->id;
        }

        $this->log->centre($me, 'remit.read', ['new' => (string) $added, 'known' => (string) $old]);

        return ['added' => $added, 'known' => $old, 'ids' => $ids];
    }

    /** After each file: finds the money at the bank, writes down what is sure, and matches the other sure lines of the bank. */
    public function auto(Centre $centre, StaffMember $me): int
    {
        $this->months->alone();
        $n = 0;

        foreach ($this->ties(Remit::query()->whereNull('line_id')->where('cents', '>', 0)->orderBy('paid_on')->orderBy('id')->limit(200)->get()->toBase()) as $id => $lines) {
            $sure = array_column(array_filter($lines, fn (array $l): bool => $l['sure']), 'id');

            if (count($sure) === 1) {
                $this->tie($id, $sure[0], $me, true);
                $n++;
            }
        }

        foreach (Remit::query()->where(fn ($q) => $q->whereNotNull('line_id')->orWhere('cents', 0))->whereIn('id', RemitLine::query()->where('state', 'open')->select('remit_id'))->orderBy('paid_on')->orderBy('id')->limit(200)->get() as $remit) {
            $n += $this->sure($remit, $centre, $me);
        }

        return $n + $this->bank->matchSure(Country::of($centre->country), $me, true);
    }

    /**
     * Which line of the bank is this payment? Sure: the amount is the same, and only one line has the number of the payment or the name in it.
     *
     * @param  Collection<int, Remit>  $remits
     * @return array<string, list<array{id: string, day: string, cents: int, words: string, sure: bool}>>
     */
    public function ties(Collection $remits): array
    {
        if ($remits->isEmpty()) {
            return [];
        }

        $free = BankLine::query()->whereIn('cents', $remits->pluck('cents')->unique()->all())->whereNotIn('id', BankMatch::query()->whereNull('undone_at')->select('line_id'))->orderBy('day')->orderBy('id')->get()->groupBy('cents');
        $found = [];

        foreach ($remits as $r) {
            $from = Carbon::parse($r->paid_on)->subDays($this->rules->number('daysBefore'))->toDateString();
            $to = Carbon::parse($r->paid_on)->addDays($this->rules->number('daysAfter'))->toDateString();
            $fit = ($free->get($r->cents) ?? collect())->filter(fn (BankLine $l): bool => $l->day >= $from && $l->day <= $to)->values();
            $rows = $fit->map(function (BankLine $l) use ($r): array {
                $words = mb_strtolower($l->words);
                $number = mb_strlen($r->reference) > 3 && preg_match('/(?<![\p{L}\p{N}])'.preg_quote(mb_strtolower($r->reference), '/').'(?![\p{L}\p{N}])/u', $words) === 1;

                return ['id' => $l->id, 'day' => $l->day, 'cents' => $l->cents, 'words' => $l->words, 'fits' => ($number ? 2 : 0) + (int) Matcher::named($words, $r->scheme)];
            });
            $best = (int) $rows->max('fits');
            $alone = $best > 0 && $rows->where('fits', $best)->count() === 1;
            $found[$r->id] = array_values($rows->sortByDesc('fits')->map(fn (array $l): array => ['id' => $l['id'], 'day' => $l['day'], 'cents' => $l['cents'], 'words' => $l['words'], 'sure' => $alone && $l['fits'] === $best])->all());
        }

        // One line of the bank, sure for two payments: a person looks.
        $times = array_count_values(array_merge(...array_map(fn (array $f): array => array_column(array_filter($f, fn (array $l): bool => $l['sure']), 'id'), array_values($found))));

        return array_map(fn (array $f): array => array_map(fn (array $l): array => [...$l, 'sure' => $l['sure'] && $times[$l['id']] === 1], $f), $found);
    }

    public function tie(string $id, string $lineId, StaffMember $me, bool $itself = false): Remit
    {
        $this->months->alone();
        $remit = Remit::query()->lockForUpdate()->findOrFail($id);
        $remit->line_id === null || throw new Refusal('The money of this payment is found already.');
        $line = BankLine::query()->findOrFail($lineId);
        ! BankMatch::query()->where('line_id', $line->id)->whereNull('undone_at')->exists() || throw new Refusal('This line of the bank belongs to something else already. Undo it there first.');
        $line->cents === $remit->cents || throw new Refusal('The bank shows '.Money::text($line->cents).', and the list says '.Money::text($remit->cents).'.');
        $remit->update(['line_id' => $line->id, 'tied_itself' => $itself]);
        $this->rest($remit, $me, $itself);
        $this->note($remit, null, 'The money is at the bank, '.Carbon::parse($line->day)->format('j M Y').($itself ? '. Found by itself' : ''), $me);

        return $remit;
    }

    /** It was the wrong line of the bank. Only while no claim is written down with it. */
    public function untie(string $id, StaffMember $me): void
    {
        $this->months->alone();
        $remit = Remit::query()->lockForUpdate()->findOrFail($id);
        $remit->line_id !== null || throw new Refusal('No line of the bank belongs to it.');
        ! RemitLine::query()->where(['remit_id' => $remit->id, 'state' => 'done'])->exists() || throw new Refusal('Claims are written down with this money. Take them back first.');
        BankMatch::query()->where('line_id', $remit->line_id)->whereNull('undone_at')->update(['undone_at' => now(), 'undone_by' => $me->id]);
        $remit->update(['line_id' => null, 'tied_itself' => false]);
        $this->note($remit, null, 'It was another line of the bank', $me);
    }

    /** All lines of one payment where nothing speaks against it. */
    public function sure(Remit $remit, Centre $centre, StaffMember $me): int
    {
        $lines = RemitLine::query()->where(['remit_id' => $remit->id, 'state' => 'open'])->orderBy('n')->get()->toBase();
        $n = 0;

        foreach ($this->finder->find($remit, $lines) as $id => $f) {
            if ($f['sure']) {
                $this->write($remit, $lines->firstOrFail(fn (RemitLine $l): bool => $l->id === $id), $f, 'itself', $centre, $me);
                $n++;
            }
        }

        $n === 0 || $this->rest($remit, $me, true);

        return $n;
    }

    /** One tap of a person. The number of the bill when it is another one than we thought. */
    public function settle(string $id, string $lineId, ?int $number, Centre $centre, StaffMember $me): Bill
    {
        $this->months->alone();
        [$remit, $line] = $this->open($id, $lineId);
        $remit->line_id !== null || $remit->cents === 0 || throw new Refusal('First find the money at the bank. Without it nothing is written down.');
        $found = $number === null ? $this->finder->find($remit, collect([$line]))[$line->id] : $this->finder->one($remit, $line, Bill::query()->with(['payments', 'creditNote', 'lines'])->whereNull('corrects_id')->where('number', $number)->first() ?? throw new Refusal("There is no bill {$number}."));
        $found['bill'] !== null || throw new Refusal('Type the number of the bill.');
        $this->write($remit, $line, $found, 'person', $centre, $me);
        $this->rest($remit, $me, false);

        return $found['bill'];
    }

    /** Nobody knows it, or it is not for us. The money stays on the list of money without a place. */
    public function aside(string $id, string $lineId, string $why, StaffMember $me): void
    {
        [$remit, $line] = $this->open($id, $lineId);
        $line->update(['state' => 'aside', 'done_by' => $me->id, 'done_at' => now()]);
        $this->note($remit, $line, "Put aside: {$why}", $me);
    }

    /** Takes one line back. What was written down before stays, with the opposite below it. */
    public function undo(string $id, string $lineId, Centre $centre, StaffMember $me): void
    {
        $this->months->alone();
        $remit = Remit::query()->lockForUpdate()->findOrFail($id);
        $line = RemitLine::query()->where('remit_id', $remit->id)->lockForUpdate()->findOrFail($lineId);
        $line->state !== 'open' || throw new Refusal('This line is open already.');

        if ($line->state === 'done') {
            $this->takeBack($remit, $line, Country::of($centre->country), $me);
        }

        $line->update(['state' => 'open', 'how' => '', 'bill_id' => null, 'payment_id' => null, 'made' => false, 'answer_id' => null, 'made_answer' => false, 'done_by' => null, 'done_at' => null]);
        $this->note($remit, $line, 'Taken back', $me);
        $this->rest($remit, $me, false);
        $this->log->centre($me, 'remit.undone', ['amount' => Money::text($line->cents)]);
    }

    private function takeBack(Remit $remit, RemitLine $line, Country $country, StaffMember $me): void
    {
        $payment = $line->payment_id === null ? null : Payment::query()->findOrFail($line->payment_id);
        BankMatch::query()->where(['kind' => 'payment', 'target_id' => $line->payment_id])->whereNull('undone_at')->update(['undone_at' => now(), 'undone_by' => $me->id]);

        if ($payment !== null && $line->made) {
            $back = $this->cash->undo($payment, 'The payment of the medical aid was matched with the wrong bill', $country, $me);

            // Two lines on two days, and the bank shows neither: together they are nothing on this line of the bank.
            if ($back->day !== $payment->day && $remit->line_id !== null) {
                foreach ([$payment, $back] as $p) {
                    BankMatch::create(['line_id' => $remit->line_id, 'kind' => 'payment', 'target_id' => $p->id, 'cents' => $p->amount_cents, 'made_by' => $me->id]);
                }
            }
        }

        $answer = $line->answer_id === null ? null : ClaimAnswer::query()->find($line->answer_id);

        if ($answer !== null) {
            $claim = Claim::query()->lockForUpdate()->findOrFail($answer->claim_id);
            // Ours goes. One that came from the medical aid waits again.
            $line->made_answer ? ($claim->answer_id === $answer->id && $claim->update(['answer_id' => null, 'answer_kind' => null])) : $answer->update(['confirmed_by' => null, 'confirmed_at' => null, 'payment_id' => null]);
            ClaimLine::create(['claim_id' => $claim->id, 'words' => 'The payment of the medical aid was matched with the wrong bill, and is taken back', 'actor' => $me->name]);
        }
    }

    /** @param  array{bill: ?Bill, claim: ?Claim, there: ?string, sure: bool, why: list<string>, but: list<string>}  $f */
    private function write(Remit $remit, RemitLine $line, array $f, string $how, Centre $centre, StaffMember $me): void
    {
        $country = Country::of($centre->country);
        $bill = $f['bill'] ?? throw new Refusal('Type the number of the bill.');
        $claim = $f['claim'];
        [$payment, $answer, $made, $wrote] = [$f['there'] === null ? null : Payment::query()->findOrFail($f['there']), null, false, false];

        if ($line->cents < 0) {
            $payment = $this->cash->aidTookBack($bill, -$line->cents, $line->said['words'] === '' ? "Taken back by {$remit->scheme}" : $line->said['words'], $country, $me);
            $claim === null || ClaimLine::create(['claim_id' => $claim->id, 'words' => 'The medical aid took back '.Money::text(-$line->cents), 'actor' => $me->name]);
            $made = true;
        } elseif ($payment === null) {
            $claim === null || $claim->state === 'given' || throw new Refusal('The claim of this bill is not marked as sent. Open the claim first.');
            $line->cents <= max(0, $bill->open()) || throw new Refusal($bill->open() <= 0 ? "Nothing is open on bill {$bill->number}." : 'Only '.Money::text($bill->open())." is open on bill {$bill->number}.");

            if ($claim !== null && $this->answers->on($centre)) {
                [$answer, $wrote] = $this->answer($remit, $line, $bill, $claim, $centre, $me);
                $this->answers->book($claim->id, $answer->id, $line->cents, $centre, $me);
                $payment = Payment::query()->find($answer->refresh()->payment_id);
            } elseif ($line->cents > 0) {
                $payment = $this->cash->receive($bill, PayWay::MedicalAid, $line->cents, (string) str()->uuid(), $country, $me);
            }

            $made = $payment !== null;
        }

        $payment === null || $remit->line_id === null || BankMatch::create(['line_id' => $remit->line_id, 'kind' => 'payment', 'target_id' => $payment->id, 'cents' => $payment->amount_cents, 'made_by' => $me->id]);
        $line->update(['state' => 'done', 'how' => $how, 'bill_id' => $bill->id, 'payment_id' => $payment?->id, 'made' => $made, 'answer_id' => $answer?->id, 'made_answer' => $wrote, 'done_by' => $me->id, 'done_at' => now()]);
        $this->note($remit, $line, ($how === 'itself' ? 'By itself: ' : 'By hand: ')."bill {$bill->number}, ".Money::text($line->cents).($how === 'itself' ? '. '.implode(', ', $f['why']) : ''), $me);
    }

    /**
     * The answer that waits, or a new one from this line.
     *
     * @return array{ClaimAnswer, bool}
     */
    private function answer(Remit $remit, RemitLine $line, Bill $bill, Claim $claim, Centre $centre, StaffMember $me): array
    {
        $now = ClaimAnswer::query()->find($claim->answer_id);

        if ($now !== null && $now->confirmed_at === null && $now->kind !== 'needs') {
            return [$now, false];
        }

        $parts = Sum::spread($line->cents, array_values($bill->lines->map(fn (BillLine $l): int => $l->amount_cents)->all()));
        $this->answers->byHand($claim->id, ['number' => (string) $bill->number, 'needs' => false, 'day' => $remit->paid_on, 'reference' => mb_substr($remit->reference, 0, 40), 'words' => '', 'lines' => array_map(fn (int $c): array => ['cents' => $c, 'code' => '', 'words' => $line->said['words']], $parts)], (string) str()->uuid(), $centre, $me);

        return [ClaimAnswer::query()->findOrFail($claim->refresh()->answer_id), true];
    }

    /** What has no claim yet stands on the line of the bank too. So the line always adds up. */
    private function rest(Remit $remit, StaffMember $me, bool $itself): void
    {
        if ($remit->line_id === null) {
            return;
        }

        BankMatch::query()->where(['kind' => 'remit', 'target_id' => $remit->id])->whereNull('undone_at')->update(['undone_at' => now(), 'undone_by' => $me->id]);
        $rows = BankMatch::query()->where('line_id', $remit->line_id)->whereNull('undone_at')->get();
        $rest = $remit->cents - (int) $rows->sum('cents');
        ($rest !== 0 || $rows->isEmpty()) && BankMatch::create(['line_id' => $remit->line_id, 'kind' => 'remit', 'target_id' => $remit->id, 'cents' => $rest, 'made_by' => $me->id]);
        BankMatch::query()->where('line_id', $remit->line_id)->whereNull('undone_at')->update(['by_itself' => $itself || $remit->tied_itself]);
    }

    /** @return array{Remit, RemitLine} */
    private function open(string $id, string $lineId): array
    {
        $remit = Remit::query()->lockForUpdate()->findOrFail($id);
        $line = RemitLine::query()->where('remit_id', $remit->id)->lockForUpdate()->findOrFail($lineId);
        $line->state === 'open' || throw new Refusal('Somebody has done this line already.');

        return [$remit, $line];
    }

    private function note(Remit $remit, ?RemitLine $line, string $words, StaffMember $me): void
    {
        RemitNote::create(['remit_id' => $remit->id, 'line_id' => $line?->id, 'words' => $words, 'by_id' => $me->id]);
    }
}
