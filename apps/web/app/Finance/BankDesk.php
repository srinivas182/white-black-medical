<?php

declare(strict_types=1);

namespace App\Finance;

use App\Activity\ActivityLog;
use App\Bills\Bill;
use App\Bills\CashDesk;
use App\Bills\Payment;
use App\Bills\PayWay;
use App\Bills\Safe;
use App\Bills\SafeMove;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Matching\Remit;
use App\Prices\Money;
use App\Refusal;
use App\Tenancy\CentreContext;
use App\Updates\Updates;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/** Compares the file of the bank with what the centre wrote down. We suggest, a person decides. We are never connected to the bank. */
final readonly class BankDesk
{
    private const int SHOWN = 40;

    public function __construct(private ActivityLog $log, private Months $months, private FinanceRules $rules, private Matcher $matcher, private CashDesk $cash, private Safe $safe, private Costs $costs, private CentreContext $context, private Updates $updates) {}

    /**
     * @param  ?Closure(list<string>): ?array<string, int>  $known  Columns that a person has chosen before
     * @return array{added: int, known: int}
     */
    public function read(string $file, bool $other, Country $country, StaffMember $by, ?Closure $known = null): array
    {
        $found = BankFileReader::read($file, $known);
        $lines = $found['lines'];
        $today = $country->today();
        count($lines) <= $this->rules->bank['mostLines'] || throw new Refusal('This file is too long. Download fewer months.');
        $days = array_map(fn (array $l): string => $l['day'], $lines);
        max($days) <= $today->toDateString() || throw new Refusal('There is a day in this file that is still to come. Look if it is the right file.');
        min($days) >= $today->copy()->subDays($this->rules->bank['oldestDays'])->toDateString() || throw new Refusal('This file goes back too far. Download fewer months.');
        $this->months->alone();

        $mark = $found['account'] === null ? null : $this->mark("account:{$found['account']}");
        $main = BankFile::query()->whereNotNull('account_mark')->oldest()->value('account_mark');

        if ($mark !== null && $main !== null && ! $other && ! BankFile::query()->where('account_mark', $mark)->exists()) {
            throw new OtherAccount(substr((string) $found['account'], -4));
        }

        // The words are left out: the same line reads differently as OFX and as CSV. Two equal amounts on one day are counted.
        $account = $mark === null || $main === null || $mark === $main ? 'main' : $mark;
        $seen = [];
        $rows = [];

        foreach ($lines as $l) {
            if ($l['cents'] === 0) {
                continue;
            }

            $n = $seen["{$l['day']}|{$l['cents']}"] = ($seen["{$l['day']}|{$l['cents']}"] ?? 0) + 1;
            $rows[$this->mark("line:{$account}|{$l['day']}|{$l['cents']}|{$n}")] = $l;
        }

        $known = [];

        foreach (array_chunk(array_keys($rows), 1000) as $some) {
            $known = [...$known, ...BankLine::query()->whereIn('mark', $some)->pluck('mark')->all()];
        }

        $new = array_diff_key($rows, array_flip($known));
        $written = BankFile::create(['account_mark' => $mark, 'account_end' => $found['account'] === null ? null : substr($found['account'], -4), 'from_on' => min($days), 'to_on' => max($days), 'added' => count($new), 'known' => count($rows) - count($new), 'made_by' => $by->id]);
        $insert = [];

        foreach ($new as $key => $l) {
            $insert[] = [...(new BankLine(['file_id' => $written->id, ...$l, 'mark' => $key]))->getAttributes(), 'id' => (string) str()->uuid7(), 'centre_id' => $this->context->requireCentreId(), 'created_at' => now()];
        }

        foreach (array_chunk($insert, 500) as $some) {
            BankLine::query()->insert($some);
        }

        $this->log->centre($by, 'bank.read', ['new' => (string) count($new), 'known' => (string) $written->known]);

        return ['added' => count($new), 'known' => $written->known];
    }

    /** @param  list<string>  $ids */
    public function match(string $lineId, string $kind, array $ids, Country $country, StaffMember $by): void
    {
        $this->months->alone();
        $line = $this->free($lineId);
        $ids = array_values(array_unique($ids));
        $ids !== [] || throw new Refusal('Choose what this line belongs to.');

        match ($kind) {
            'payments' => $this->payments($line, $ids, $country, $by),
            'deposit' => $this->deposit($line, $ids[0], $country, $by),
            'cost' => $this->costs($line, $ids, $country, $by),
            'statement' => $this->statement($line, $ids[0], $by),
            'bill' => $this->bill($line, $ids[0], $country, $by),
            default => throw new Refusal('Choose what this line belongs to.'),
        };
        $this->log->centre($by, 'bank.matched', ['day' => $line->day, 'amount' => $this->amount($line, $country)]);
    }

    /** Money that has nothing to do with bills or costs, such as a loan or money of the owner. */
    public function other(string $lineId, string $words, Country $country, StaffMember $by): void
    {
        $this->months->alone();
        $line = $this->free($lineId);
        $this->write($line, 'other', null, $line->cents, $by, $words);
        $this->log->centre($by, 'bank.matched', ['day' => $line->day, 'amount' => $this->amount($line, $country)]);
    }

    /** The bank shows a cost that nobody wrote down. It still needs a yes. */
    public function newCost(string $lineId, string $kind, string $name, Country $country, StaffMember $by): CentreCost
    {
        $this->months->alone();
        $line = $this->free($lineId);
        $cost = $this->costs->add(['kind' => $kind, 'name' => $name, 'from' => '', 'words' => $this->late($line), 'cents' => -$line->cents, 'vat' => 0, 'day' => $this->dayFor($line, $country), 'due' => $line->day, 'repeats' => false, 'key' => (string) str()->uuid()], null, $country, $by, $line->day);
        $this->write($line, 'cost', $cost->id, $line->cents, $by);
        $this->log->centre($by, 'bank.matched', ['day' => $line->day, 'amount' => $this->amount($line, $country)]);

        return $cost;
    }

    /** All lines where exactly one thing fits, and a name, a number or the whole day agrees. */
    public function matchSure(Country $country, StaffMember $by, bool $itself = false): int
    {
        $this->months->alone();
        $lines = $this->openLines()->get();
        $n = 0;

        foreach ($this->matcher->suggest($lines) as $lineId => $suggestions) {
            $sure = $suggestions[0] ?? null;

            if ($sure === null || ! $sure['sure']) {
                continue;
            }

            try {
                $this->match($lineId, $sure['kind'], $sure['ids'], $country, $by);
                $itself && BankMatch::query()->where('line_id', $lineId)->whereNull('undone_at')->update(['by_itself' => true]);
                $n++;
            } catch (Refusal) {
                // For example the own deposit: somebody else has to look at it. The line stays open.
            }
        }

        return $n;
    }

    public function undo(string $lineId, Country $country, StaffMember $by): void
    {
        $this->months->alone();
        $line = BankLine::query()->findOrFail($lineId);
        $matches = BankMatch::query()->where('line_id', $line->id)->whereNull('undone_at')->get();
        $matches->isNotEmpty() || throw new Refusal('This line is open already.');
        Remit::query()->where('line_id', $line->id)->exists() && throw new Refusal('This is the payment of a medical aid with a list. Open it under "Medical aids" and change it there.');

        foreach ($matches as $m) {
            $cost = in_array($m->kind, ['cost', 'fee'], true) ? CentreCost::query()->findOrFail($m->target_id) : null;

            if ($m->kind === 'fee' && $cost !== null) {
                ! $this->months->isClosed($cost->day) || throw new Refusal('The fee of this line counts in a closed month. Write a correction in this month.');
                $cost->update(['ended' => 'cancelled', 'ended_because' => 'The match at the bank was undone.']);
            }

            $m->kind === 'cost' && $cost?->update(['paid_on' => null]);
            $m->kind === 'statement' && DoctorStatement::query()->whereKey($m->target_id)->update(['paid_on' => null]);
            $m->update(['undone_at' => now(), 'undone_by' => $by->id]);
        }

        $this->log->centre($by, 'bank.undone', ['day' => $line->day, 'amount' => $this->amount($line, $country)]);
    }

    /** @return array<string, mixed> */
    public function page(string $only, Country $country): array
    {
        $names = StaffMember::query()->get()->mapWithKeys(fn (StaffMember $m): array => [$m->id => $m->name]);
        $open = $this->openLines()->get();
        $suggestions = $this->matcher->suggest($open);
        $done = $only === 'done' ? BankLine::query()->whereIn('id', $this->matched())->orderByDesc(BankMatch::query()->selectRaw('max(created_at)')->whereColumn('line_id', 'bank_lines.id')->whereNull('undone_at'))->orderByDesc('day')->orderByDesc('id')->limit(self::SHOWN)->get() : collect();
        $matches = BankMatch::query()->whereIn('line_id', $done->pluck('id'))->whereNull('undone_at')->get()->groupBy('line_id');
        $remits = Remit::query()->whereIn('line_id', $done->pluck('id'))->pluck('id', 'line_id');
        $first = $country->today()->startOfMonth()->subMonthsNoOverflow(5);
        $months = array_map(fn (int $i): string => $first->copy()->addMonthsNoOverflow($i)->toDateString(), range(0, 5));
        $sums = BankLine::query()->toBase()->where('day', '>=', $months[0])->selectRaw("to_char(day, 'YYYY-MM-01') as month, coalesce(sum(cents) filter (where cents > 0), 0) as came, coalesce(-sum(cents) filter (where cents < 0), 0) as went")->groupBy('month')->get()->keyBy('month');
        $of = fn (string $m, string $what): int => (int) ($sums->get($m)->{$what} ?? 0);

        return [
            'only' => $only,
            'lines' => array_values($only === 'done'
                ? $done->map(fn (BankLine $l): array => [...$this->front($l), 'suggestions' => [], 'match' => $this->said($matches->get($l->id)?->all() ?? [], $names->all()), 'remit' => $remits->get($l->id)])->all()
                : $open->take(self::SHOWN)->map(fn (BankLine $l): array => [...$this->front($l), 'suggestions' => $suggestions[$l->id] ?? [], 'match' => null])->all()),
            'numbers' => ['open' => BankLine::query()->whereNotIn('id', $this->matched())->count(), 'sure' => count(array_filter($suggestions, fn (array $s): bool => $s !== [] && $s[0]['sure'])), 'in' => $of($months[5], 'came'), 'out' => $of($months[5], 'went')],
            'files' => array_values(BankFile::query()->orderByDesc('created_at')->limit(6)->get()->map(fn (BankFile $f): array => ['id' => $f->id, 'day' => $f->created_at->copy()->setTimezone($country->timezone)->toDateString(), 'from' => $f->from_on, 'to' => $f->to_on, 'added' => $f->added, 'known' => $f->known, 'account' => $f->account_end, 'by' => $names[$f->made_by] ?? ''])->all()),
            'months' => ['labels' => array_map(fn (string $m): string => Carbon::parse($m)->format('M'), $months), 'in' => array_map(fn (string $m): int => $of($m, 'came'), $months), 'out' => array_map(fn (string $m): int => $of($m, 'went'), $months)],
            'choices' => $this->matcher->choices($open),
        ];
    }

    /** @param  list<string>  $ids */
    private function payments(BankLine $line, array $ids, Country $country, StaffMember $by): void
    {
        $payments = Payment::query()->whereKey($ids)->whereNotIn('id', Matcher::never())->get();
        $payments->count() === count($ids) && $payments->every(fn (Payment $p): bool => $p->way !== PayWay::Cash) || throw new Refusal('Choose the payments again.');
        ! BankMatch::query()->where('kind', 'payment')->whereIn('target_id', $ids)->whereNull('undone_at')->exists() || throw new Refusal('One of these payments belongs to another line already.');
        $sum = (int) $payments->sum('amount_cents');
        $fee = $sum - $line->cents;

        if ($fee !== 0 && ! self::isFee($line, $sum, $payments->every(fn (Payment $p): bool => in_array($p->way, [PayWay::Card, PayWay::Online], true)), $this->rules->bank['mostFeePercent'])) {
            throw new Refusal('The payments are '.Money::text(abs($sum), $country->sign).', and the bank says '.$this->amount($line, $country).'. Only card and online money may be a little less, because of the fee.');
        }

        foreach ($payments as $p) {
            $this->write($line, 'payment', $p->id, $p->amount_cents, $by);
        }

        if ($fee > 0) {
            // The bank has taken it already. So it is a cost, and it is paid.
            $cost = CentreCost::create(['kind' => 'bank', 'about' => ['name' => 'Fee for card or online money', 'from' => '', 'words' => 'Taken off by the bank. '.$this->late($line)], 'cents' => $fee, 'day' => $this->dayFor($line, $country), 'due_on' => $line->day, 'paid_on' => $line->day, 'made_by' => $by->id, 'approved_by' => $by->id, 'approved_at' => now(), 'key' => (string) str()->uuid()]);
            $this->write($line, 'fee', $cost->id, -$fee, $by);
        }
    }

    public static function isFee(BankLine $line, int $sum, bool $byCard, int $mostPercent): bool
    {
        return $byCard && $line->cents > 0 && $sum > $line->cents && ($sum - $line->cents) * 100 <= $sum * $mostPercent;
    }

    private function deposit(BankLine $line, string $id, Country $country, StaffMember $by): void
    {
        $move = SafeMove::query()->findOrFail($id);
        -$move->amount_cents === $line->cents || throw new Refusal('This deposit has another amount.');
        $this->once('deposit', $move->id);
        $this->safe->seenAtBank($move, $country, $by);
        $this->write($line, 'deposit', $move->id, $line->cents, $by);
    }

    /**
     * One line can pay several bills of a store, less what went back. And one bill can be paid in parts.
     *
     * @param  list<string>  $ids
     */
    private function costs(BankLine $line, array $ids, Country $country, StaffMember $by): void
    {
        $costs = CentreCost::query()->whereNull('ended')->whereKey($ids)->get();
        $costs->count() === count($ids) || throw new Refusal('Choose the costs again.');
        $costs->every(fn (CentreCost $c): bool => $c->approved_by !== null) || throw new Refusal('First somebody has to say yes to this cost.');
        $parts = CentreCost::parts($ids);
        $rest = $costs->mapWithKeys(fn (CentreCost $c): array => [$c->id => $c->cents - $parts[$c->id]])->all();
        in_array(0, $rest, true) && throw new Refusal('This belongs to another line of the bank already.');
        $sum = array_sum($rest);
        $out = -$line->cents;

        // A part of one bill. More than the bill, or money in the other direction, is a mistake.
        if ($sum !== $out && count($ids) === 1 && $this->updates->has(MoneyCheck::UPDATE, $this->centre()) && $costs->sole()->paid_on === null && ($sum <=> 0) === ($out <=> 0) && abs($out) < abs($sum)) {
            $this->write($line, 'cost', $ids[0], $line->cents, $by);

            return;
        }

        $sum === $out || throw new Refusal((count($ids) === 1 ? 'This cost is ' : 'Together that is ').($sum < 0 ? 'minus ' : '').Money::text(abs($sum), $country->sign).'. The bank says '.$this->amount($line, $country).'.');

        foreach ($costs as $cost) {
            $cost->paid_on !== null || $cost->update(['paid_on' => $line->day]);
            $this->write($line, 'cost', $cost->id, -$rest[$cost->id], $by);
        }
    }

    private function centre(): Centre
    {
        return Centre::query()->findOrFail($this->context->requireCentreId());
    }

    private function statement(BankLine $line, string $id, StaffMember $by): void
    {
        $statement = DoctorStatement::newest()->findOrFail($id);
        $statement->state === 'agreed' && $statement->total() === -$line->cents || throw new Refusal('This statement has another amount, or the doctor did not say yes yet.');
        $this->once('statement', $statement->id);
        $statement->paid_on !== null || $statement->update(['paid_on' => $line->day]);
        $this->write($line, 'statement', $statement->id, $line->cents, $by);
    }

    /** The money is there, but nobody wrote it down. The payment gets the day of today, as every payment. */
    private function bill(BankLine $line, string $id, Country $country, StaffMember $by): void
    {
        $line->cents > 0 || throw new Refusal('This money went out.');
        $payment = $this->cash->receive(Bill::query()->findOrFail($id), PayWay::BankTransfer, $line->cents, (string) str()->uuid(), $country, $by);
        $this->write($line, 'payment', $payment->id, $line->cents, $by);
    }

    private function once(string $kind, string $target): void
    {
        ! BankMatch::query()->where(['kind' => $kind, 'target_id' => $target])->whereNull('undone_at')->exists() || throw new Refusal('This belongs to another line of the bank already.');
    }

    private function write(BankLine $line, string $kind, ?string $target, int $cents, StaffMember $by, ?string $words = null): void
    {
        BankMatch::create(['line_id' => $line->id, 'kind' => $kind, 'target_id' => $target, 'cents' => $cents, 'words' => $words, 'made_by' => $by->id]);
    }

    private function free(string $id): BankLine
    {
        $line = BankLine::query()->findOrFail($id);
        ! BankMatch::query()->where('line_id', $line->id)->whereNull('undone_at')->exists() || throw new Refusal('This line has a match already.');

        return $line;
    }

    /** A cost of a closed month counts today. The words keep the real day. */
    private function dayFor(BankLine $line, Country $country): string
    {
        return $this->months->isClosed($line->day) ? $country->today()->toDateString() : $line->day;
    }

    private function late(BankLine $line): string
    {
        return "At the bank on {$line->day}";
    }

    /** @return Builder<BankLine> */
    private function openLines(): Builder
    {
        return BankLine::query()->whereNotIn('id', $this->matched())->orderByDesc('day')->orderByDesc('id')->limit(500);
    }

    /** @return Builder<BankMatch> */
    private function matched(): Builder
    {
        return BankMatch::query()->whereNull('undone_at')->select('line_id');
    }

    /** @return array{id: string, day: string, cents: int, words: string} */
    private function front(BankLine $l): array
    {
        return ['id' => $l->id, 'day' => $l->day, 'cents' => $l->cents, 'words' => $l->words];
    }

    /**
     * @param  array<array-key, BankMatch>  $matches
     * @param  array<string, string>  $names
     * @return ?array{title: string, by: string, words: string}
     */
    private function said(array $matches, array $names): ?array
    {
        $matches = array_values($matches);

        if ($matches === []) {
            return null;
        }

        $payments = count(array_filter($matches, fn (BankMatch $m): bool => $m->kind === 'payment'));
        $fee = -array_sum(array_map(fn (BankMatch $m): int => $m->kind === 'fee' ? $m->cents : 0, $matches));
        $first = $matches[0];

        return [
            'title' => match ($first->kind) {
                'deposit' => 'Deposit from the safe', 'cost' => count($matches) > 1 ? count($matches).' costs' : 'Cost: '.(CentreCost::query()->find($first->target_id)->about['name'] ?? ''), 'statement' => 'Share of a doctor', 'other' => 'Something else', 'remit' => 'Payment of a medical aid. Not every claim in it is known yet',
                default => ($payments === 1 ? '1 payment' : "{$payments} payments").($fee > 0 ? ', and a fee of '.Money::text($fee) : ''),
            },
            'by' => $names[$first->made_by] ?? '', 'words' => $first->words ?? '',
        ];
    }

    private function amount(BankLine $line, Country $country): string
    {
        return ($line->cents < 0 ? 'minus ' : '').Money::text(abs($line->cents), $country->sign);
    }

    private function mark(string $text): string
    {
        return hash_hmac('sha256', "bank:{$this->context->requireCentreId()}:{$text}", config()->string('app.key'));
    }
}
