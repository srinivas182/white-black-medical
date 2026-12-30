<?php

declare(strict_types=1);

namespace App\Finance;

use App\Bills\Bill;
use App\Bills\Payment;
use App\Bills\PayWay;
use App\Bills\SafeMove;
use App\Centres\StaffMember;
use App\LocalMoney\LocalPayment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Finds what a line of the bank can belong to. "Sure" means: only one thing fits, no other line fits it too, and a name, a number or a whole day agrees.
 *
 * @phpstan-type Suggestion array{kind: string, ids: list<string>, title: string, more: string, fee: int, sure: bool}
 * @phpstan-type Paid array{id: string, way: PayWay, cents: int, day: string, at: int, bill: int, patient: string, scheme: string}
 */
final readonly class Matcher
{
    private const array WAYS = ['bank_transfer', 'medical_aid', 'card', 'online'];

    private const int MOST = 3;

    /** How long card money needs, with a weekend in it. */
    private const int CARD_DAYS = 4;

    private const array PLAIN = ['demo', 'medical', 'scheme', 'schemes', 'fund', 'funds', 'aid', 'health', 'healthcare', 'medihealth', 'society', 'plan', 'the', 'and', 'for', 'pty', 'ltd', 'south', 'africa', 'african'];

    private const string CARD = '/\b(card|cards|merchant|speedpoint|settlement|terminal|pos)\b/u';

    public function __construct(private FinanceRules $rules) {}

    /**
     * @param  Collection<int, BankLine>  $lines
     * @return array<string, list<Suggestion>> By line
     */
    public function suggest(Collection $lines): array
    {
        if ($lines->isEmpty()) {
            return [];
        }

        $payments = $this->plain($this->freePayments($lines));
        $byAmount = [];

        foreach ($payments as $p) {
            $byAmount[$p['cents']][] = $p;
        }

        $groups = self::groups($payments);
        $deposits = SafeMove::query()->where('kind', 'bank')->whereNotIn('id', SafeMove::query()->whereNotNull('undoes_id')->select('undoes_id'))->whereNotIn('id', $this->used('deposit'))->where('day', '>=', $this->from($lines))->get();
        $costs = CentreCost::query()->whereNull('ended')->whereNotNull('approved_by')->whereNotIn('id', $this->used('fee'))->where('day', '>=', Carbon::parse($this->from($lines))->subDays(120)->toDateString())->get();
        $parts = CentreCost::parts(array_values($costs->modelKeys()));
        // What the bank shows in full is finished.
        $costs = $costs->filter(fn (CentreCost $c): bool => $c->cents !== $parts[$c->id])->values();
        $statements = DoctorStatement::newest()->where('state', 'agreed')->whereNotIn('id', $this->used('statement'))->get();
        $people = StaffMember::query()->whereKey($statements->pluck('staff_member_id'))->get()->keyBy('id');
        $open = $this->billsNamed($lines);
        $found = [];

        foreach ($lines as $l) {
            $words = mb_strtolower($l->words);
            $list = [
                ...($l->cents > 0 ? $this->deposits($l, $deposits) : []),
                ...$this->single($l, $words, $byAmount[$l->cents] ?? []),
                ...($l->cents > 0 ? $this->batches($l, $words, $groups) : []),
                ...$this->costs($l, $words, $costs, $parts),
                ...($l->cents < 0 ? $statements->filter(fn (DoctorStatement $s): bool => $s->total() === -$l->cents)->map(fn (DoctorStatement $s): array => self::suggestion('statement', [$s->id], 'Share of '.($people->get($s->staff_member_id)->name ?? ''), Months::title($s->month), self::named($words, $people->get($s->staff_member_id)->name ?? '')))->all() : []),
                ...array_map(fn (Bill $b): array => self::suggestion('bill', [$b->id], "Bill {$b->number} is still open", 'Write it down as paid by bank transfer: '.$b->details['patient'], false), array_values(array_filter($open, fn (Bill $b): bool => $l->cents > 0 && $b->open() === $l->cents && self::hasNumber($words, $b->number)))),
            ];
            usort($list, fn (array $a, array $b): int => $b['sure'] <=> $a['sure']);
            // Two sure ones are none.
            count(array_filter($list, fn (array $s): bool => $s['sure'])) > 1 && $list = array_map(fn (array $s): array => [...$s, 'sure' => false], $list);
            $found[$l->id] = array_slice($list, 0, self::MOST);
        }

        return self::onceOnly($found);
    }

    /**
     * What a person can choose by hand: payments that no line of the bank shows yet.
     *
     * @param  Collection<int, BankLine>  $lines
     * @return array{payments: list<array{id: string, number: int, bill: int, day: string, way: string, cents: int}>, costs: list<array{id: string, title: string, day: string, cents: int}>}
     */
    public function choices(Collection $lines): array
    {
        if ($lines->isEmpty()) {
            return ['payments' => [], 'costs' => []];
        }

        $payments = $this->freePayments($lines)->sortByDesc('day')->take(200);
        $numbers = Bill::query()->whereIn('id', $payments->pluck('bill_id')->unique())->pluck('number', 'id');

        $costs = CentreCost::query()->whereNull('ended')->whereNotNull('approved_by')->whereNull('paid_on')->orderByDesc('day')->limit(100)->get();
        $done = CentreCost::parts(array_values($costs->modelKeys()));

        return [
            'payments' => array_values($payments->map(fn (Payment $p): array => ['id' => $p->id, 'number' => $p->number, 'bill' => (int) $numbers[$p->bill_id], 'day' => $p->day, 'way' => $p->way->label(), 'cents' => $p->amount_cents])->all()),
            'costs' => array_values($costs->map(fn (CentreCost $c): array => ['id' => $c->id, 'title' => implode(', ', array_filter([$c->about['name'], $c->about['from']])), 'day' => $c->day, 'cents' => $c->cents - $done[$c->id]])->all()),
        ];
    }

    /**
     * @param  Collection<int, BankLine>  $lines
     * @return Collection<int, Payment> With mistakes left out: they never were there
     */
    private function freePayments(Collection $lines): Collection
    {
        return Payment::query()->whereIn('way', self::WAYS)->whereBetween('day', [$this->from($lines), Carbon::parse((string) $lines->max('day'))->addDays($this->rules->bank['daysAfter'])->toDateString()])
            ->whereNotIn('id', $this->used('payment'))->whereNotIn('id', self::never())->orderBy('day')->orderBy('number')->get()->toBase();
    }

    /** @return Builder<BankMatch> Payments that the bank shows */
    public static function seen(): Builder
    {
        return BankMatch::query()->where('kind', 'payment')->whereNull('undone_at')->select('target_id');
    }

    /**
     * Written down and undone on the same day: a mistake, and both lines never were at the bank.
     * Undone on a later day the money was there, and went back. Then the bank shows both.
     * Money of a local way to pay goes to another service. It is compared there, not with the bank.
     *
     * @return Builder<Payment>
     */
    public static function never(): Builder
    {
        $pairs = fn (string $id): Builder => Payment::query()->from('payments as gone')->join('payments as first', 'first.id', '=', 'gone.undoes_id')->whereNotNull('gone.undoes_id')->whereColumn('first.day', 'gone.day')->select($id);

        return $pairs('gone.id')->union($pairs('first.id'))->union(LocalPayment::lines());
    }

    /** @param  Collection<int, BankLine>  $lines */
    private function from(Collection $lines): string
    {
        return Carbon::parse((string) $lines->min('day'))->subDays($this->rules->bank['daysBefore'])->toDateString();
    }

    /**
     * @param  Collection<int, SafeMove>  $deposits
     * @return list<Suggestion>
     */
    private function deposits(BankLine $l, Collection $deposits): array
    {
        $fit = $deposits->filter(fn (SafeMove $m): bool => -$m->amount_cents === $l->cents && $m->day <= $l->day && $m->day >= Carbon::parse($l->day)->subDays($this->rules->bank['batchDays'])->toDateString());

        return array_values($fit->map(fn (SafeMove $m): array => self::suggestion('deposit', [$m->id], 'Deposit from the safe', self::day($m->day), $fit->count() === 1))->all());
    }

    /**
     * One payment of the same amount. The nearest day first: many patients pay the same amount again and again.
     *
     * @param  list<Paid>  $payments
     * @return list<Suggestion>
     */
    private function single(BankLine $l, string $words, array $payments): array
    {
        $at = self::at($l->day);
        $card = preg_match(self::CARD, $words) === 1;
        $list = [];

        foreach ($payments as $p) {
            $byHand = $p['way'] === PayWay::BankTransfer || $p['way'] === PayWay::MedicalAid;
            $away = $at - $p['at'];

            // Money that the bank calls card money is not a transfer.
            if ($away > $this->rules->bank['daysBefore'] || -$away > $this->rules->bank['daysAfter'] || ($l->cents > 0 && (! $byHand || $card))) {
                continue;
            }

            $list[] = [$p, abs($away), self::hasNumber($words, $p['bill']) || self::named($words, $p['scheme'] === '' ? $p['patient'] : $p['scheme'])];
        }

        usort($list, fn (array $a, array $b): int => [$b[2], $a[1]] <=> [$a[2], $b[1]]);
        $near = count(array_filter($list, fn (array $f): bool => $f[2] && $f[1] <= $this->rules->bank['daysAfter']));

        return array_map(function (array $f) use ($l, $near): array {
            [$p, $away, $known] = $f;
            $title = match (true) {
                $l->cents < 0 => 'Money given back', $p['scheme'] !== '' => "Medical aid: {$p['scheme']}", default => "Bank transfer of {$p['patient']}",
            };

            return self::suggestion('payments', [$p['id']], $title, "Bill {$p['bill']}, ".self::day($p['day']), $known && $near === 1 && $away <= $this->rules->bank['daysAfter']);
        }, array_slice($list, 0, self::MOST));
    }

    /**
     * Card and online money comes as one sum for a day or a weekend, often less a fee. A medical aid pays many bills at once.
     *
     * @param  array<string, array{way: PayWay, days: list<array{day: string, at: int, cents: int, ids: list<string>}>}>  $groups
     * @return list<Suggestion>
     */
    private function batches(BankLine $l, string $words, array $groups): array
    {
        $at = self::at($l->day);
        $card = preg_match(self::CARD, $words) === 1;
        [$exact, $less] = [[], []];

        foreach ($groups as $name => ['way' => $way, 'days' => $days]) {
            if ($card && $way !== PayWay::Card) {
                continue;
            }

            foreach ($days as $end => $to) {
                if ($to['at'] > $at || $at - $to['at'] > $this->rules->bank['batchDays']) {
                    continue;
                }

                [$sum, $ids] = [0, []];

                for ($start = $end; $start >= max(0, $end - 3) && $at - $days[$start]['at'] <= $this->rules->bank['batchDays']; $start--) {
                    $sum += $days[$start]['cents'];
                    $ids = [...$days[$start]['ids'], ...$ids];
                    $more = ($start === $end ? '' : self::day($days[$start]['day']).' to ').self::day($to['day']).', '.self::count($ids);

                    // One payment of a medical aid is found already.
                    if ($sum === $l->cents && ($way !== PayWay::MedicalAid || count($ids) > 1)) {
                        $known = $way === PayWay::Card ? $card : ($way === PayWay::MedicalAid ? self::named($words, $name) : false);
                        $exact[] = [self::suggestion('payments', $ids, $name, $more, false), $at - $to['at'], $known];
                    } elseif ($start === $end && BankDesk::isFee($l, $sum, $way !== PayWay::MedicalAid, $this->rules->bank['mostFeePercent'])) {
                        $less[] = [self::suggestion('payments', $ids, $name, $more, false, $sum - $l->cents), $at - $to['at'], false];
                    }
                }
            }
        }

        $near = count(array_filter($exact, fn (array $f): bool => $f[2] && $f[1] <= self::CARD_DAYS));
        $order = fn (array $a, array $b): int => [$b[2], $a[1]] <=> [$a[2], $b[1]];
        usort($exact, $order);
        usort($less, $order);

        return [...array_map(fn (array $f): array => [...$f[0], 'sure' => $f[2] && $near === 1 && $f[1] <= self::CARD_DAYS], $exact), ...array_map(fn (array $f): array => $f[0], array_slice($less, 0, 2))];
    }

    /**
     * @param  list<Paid>  $payments
     * @return array<string, array{way: PayWay, days: list<array{day: string, at: int, cents: int, ids: list<string>}>}> Sums per day, for each way and medical aid
     */
    private static function groups(array $payments): array
    {
        $groups = [];

        foreach ($payments as $p) {
            if ($p['way'] === PayWay::BankTransfer) {
                continue;
            }

            $name = match ($p['way']) {
                PayWay::Card => 'Card money', PayWay::Online => 'Online money', default => $p['scheme'],
            };
            $day = $groups[$name]['days'][$p['day']] ?? ['day' => $p['day'], 'at' => $p['at'], 'cents' => 0, 'ids' => []];
            $groups[$name] = ['way' => $p['way'], 'days' => [...$groups[$name]['days'] ?? [], $p['day'] => [...$day, 'cents' => $day['cents'] + $p['cents'], 'ids' => [...$day['ids'], $p['id']]]]];
        }

        return array_map(fn (array $g): array => ['way' => $g['way'], 'days' => array_values($g['days'])], $groups);
    }

    /**
     * The names stand locked in the bills. They are opened once, not for each line.
     *
     * @param  Collection<int, Payment>  $payments
     * @return list<Paid>
     */
    private function plain(Collection $payments): array
    {
        $bills = [];

        foreach (Bill::query()->whereIn('id', $payments->pluck('bill_id')->unique())->get() as $b) {
            $details = $b->details;
            $bills[$b->id] = ['bill' => $b->number, 'patient' => (string) $details['patient'], 'scheme' => (string) ($details['medicalAid']['scheme'] ?? '')];
        }

        return array_values($payments->map(function (Payment $p) use ($bills): array {
            $bill = $bills[$p->bill_id];

            return ['id' => $p->id, 'way' => $p->way, 'cents' => $p->amount_cents, 'day' => $p->day, 'at' => self::at($p->day), ...$bill, 'scheme' => $p->way !== PayWay::MedicalAid ? '' : ($bill['scheme'] === '' ? 'Medical aid' : $bill['scheme'])];
        })->all());
    }

    /** Days since 1970: quick to compare. */
    private static function at(string $day): int
    {
        return intdiv((int) strtotime("{$day} UTC"), 86_400);
    }

    /**
     * @param  Collection<int, CentreCost>  $costs
     * @param  array<string, int>  $parts
     * @return list<Suggestion>
     */
    private function costs(BankLine $l, string $words, Collection $costs, array $parts): array
    {
        $away = fn (CentreCost $c): int => (int) min(abs(Carbon::parse($c->day)->diffInDays(Carbon::parse($l->day))), abs(Carbon::parse($c->due_on)->diffInDays(Carbon::parse($l->day))), $c->paid_on === null ? PHP_INT_MAX : abs(Carbon::parse($c->paid_on)->diffInDays(Carbon::parse($l->day))));
        $fit = $costs->filter(fn (CentreCost $c): bool => $c->cents - $parts[$c->id] === -$l->cents)->map(fn (CentreCost $c): array => [$c, $away($c)])->sortBy(1)->values();
        // The rent is the same every month. The one of these days counts, and it has to be the only one.
        $near = $fit->filter(fn (array $f): bool => $f[1] <= $this->rules->bank['daysAfter'])->count();

        // All open bills of one store together, less what went back.
        $together = $costs->filter(fn (CentreCost $c): bool => $c->paid_on === null && $c->about['from'] !== '')->groupBy(fn (CentreCost $c): string => $c->about['from'])->filter(fn (Collection $of): bool => $of->count() > 1 && $of->sum(fn (CentreCost $c): int => $c->cents - $parts[$c->id]) === -$l->cents)
            ->map(fn (Collection $of, string $from): array => self::suggestion('cost', array_values($of->map(fn (CentreCost $c): string => $c->id)->all()), "All open bills of {$from}", $of->count().' costs, with money that comes back taken off', false))->all();

        return array_slice([...array_values($fit->map(fn (array $f): array => self::suggestion('cost', [$f[0]->id], 'Cost: '.$f[0]->about['name'], implode(', ', array_filter([$f[0]->about['from'], 'bill of '.self::day($f[0]->day)])), $near === 1 && $f[1] <= $this->rules->bank['daysAfter'] && (self::named($words, $f[0]->about['from']) || self::named($words, $f[0]->about['name']) || $f[0]->paid_on === $l->day)))->all()), ...array_values($together)], 0, self::MOST);
    }

    /**
     * Open bills with a number that stands in one of the lines.
     *
     * @param  Collection<int, BankLine>  $lines
     * @return list<Bill>
     */
    private function billsNamed(Collection $lines): array
    {
        $numbers = $lines->filter(fn (BankLine $l): bool => $l->cents > 0)->flatMap(fn (BankLine $l): array => preg_match_all('/(?<!\d)0*(\d{1,6})(?!\d)/', $l->words, $m) > 0 ? array_map(intval(...), $m[1]) : [])->unique()->values()->all();

        return $numbers === [] ? [] : array_values(Bill::query()->with(['creditNote', 'payments'])->whereNull('corrects_id')->whereIn('number', array_slice($numbers, 0, 1000))->get()->all());
    }

    /** @return Builder<BankMatch> */
    private function used(string $kind): Builder
    {
        return BankMatch::query()->where('kind', $kind)->whereNull('undone_at')->whereNotNull('target_id')->select('target_id');
    }

    /**
     * The same payment sure for two lines: then a person has to look.
     *
     * @param  array<string, list<Suggestion>>  $found
     * @return array<string, list<Suggestion>>
     */
    private static function onceOnly(array $found): array
    {
        $times = array_count_values(array_merge(...array_map(fn (array $list): array => isset($list[0]) && $list[0]['sure'] ? $list[0]['ids'] : [], array_values($found))));

        return array_map(fn (array $list): array => array_map(fn (array $s): array => [...$s, 'sure' => $s['sure'] && array_filter($s['ids'], fn (string $id): bool => ($times[$id] ?? 0) !== 1) === []], $list), $found);
    }

    /**
     * @param  list<string>  $ids
     * @return Suggestion
     */
    private static function suggestion(string $kind, array $ids, string $title, string $more, bool $sure, int $fee = 0): array
    {
        return ['kind' => $kind, 'ids' => $ids, 'title' => $title, 'more' => $more, 'fee' => $fee, 'sure' => $sure];
    }

    /** @param  list<string>  $ids */
    private static function count(array $ids): string
    {
        return count($ids) === 1 ? '1 payment' : count($ids).' payments';
    }

    /** A number of one or two digits stands everywhere. */
    private static function hasNumber(string $words, int $number): bool
    {
        return $number > 99 && preg_match('/(?<!\d)0*'.$number.'(?!\d)/', $words) === 1;
    }

    /** The longest word that is really a name stands in the line, as a whole word. "Medical" or "scheme" stands in the name of nearly every medical aid. */
    public static function named(string $words, string $name): bool
    {
        $all = array_filter(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($name)) ?: [], fn (string $p): bool => mb_strlen($p) > 2);
        $own = array_diff($all, self::PLAIN);
        // A short word is enough only when plain words stand beside it, as in "Scheme Red".
        $parts = array_filter($own, fn (string $p): bool => mb_strlen($p) > 3 || count($own) < count($all));
        usort($parts, fn (string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));

        return $parts !== [] && preg_match('/(?<!\p{L})'.preg_quote($parts[0], '/').'(?!\p{L})/u', $words) === 1;
    }

    private static function day(string $day): string
    {
        return Carbon::parse($day)->format('j M');
    }
}
