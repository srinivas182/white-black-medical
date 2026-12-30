<?php

declare(strict_types=1);

namespace App\Finance;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Bills\Drawer;
use App\Bills\Payment;
use App\Bills\PayWay;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Files\Table;
use App\LocalMoney\LocalPayment;
use App\Prices\Money;
use App\Refusal;
use App\Updates\Updates;
use Illuminate\Support\Carbon;

/**
 * Is all money there? Green, or a list of what does not fit, with an amount, a person and a next step.
 * A line goes away when it is solved, or when somebody else has looked at it and written why. It never changes an amount.
 *
 * @phpstan-import-type Item from MoneyFinder
 */
final readonly class MoneyCheck
{
    public const string UPDATE = 'money_check';

    public function __construct(private MoneyFinder $finder, private Months $months, private FinanceRules $rules, private ActivityLog $log, private Updates $updates) {}

    public function on(Centre $centre): bool
    {
        return $this->updates->has(self::UPDATE, $centre) && $this->updates->has(Months::UPDATE, $centre);
    }

    /** For the page of the month. */
    public function open(string $month, Centre $centre): int
    {
        return $this->count($this->parts($month, $centre));
    }

    /** @return array<string, mixed> */
    public function page(string $month, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $end = min(Months::end($month), $country->today()->toDateString());
        $sums = $this->finder->sums($month, $end, $country);
        $parts = $this->parts($month, $centre, $sums);
        $alone = $this->alone($me);
        $parts = array_map(fn (array $p): array => [...$p, 'items' => array_map(fn (array $i): array => [
            ...array_diff_key($i, ['who' => 0]), 'mayAnswer' => $i['answer'] === null && $p['key'] !== 'sums' && ($i['who'] !== $me->id || $alone), 'own' => $i['who'] === $me->id && ! $alone,
        ], $p['items'])], $parts);
        $open = array_merge(...array_map(fn (array $p): array => array_values(array_filter($p['items'], fn (array $i): bool => $i['answer'] === null)), $parts));
        $ways = $this->ways($month, $end);

        return [
            'month' => $month, 'title' => Months::title($month), 'months' => $this->months->choices($country), 'until' => $end, 'closed' => $this->months->isClosed($month),
            'parts' => $parts, 'open' => $this->count($parts), 'amount' => (int) array_sum(array_map(fn (array $i): int => (int) abs($i['cents']), $open)) + (int) array_sum(array_map(fn (array $p): int => (int) abs($p['moreCents']), $parts)),
            'ways' => $ways, 'exact' => $this->exact(), 'sums' => array_map(fn (array $s): array => array_diff_key($s, ['key' => 0]), $sums),
        ];
    }

    /** Somebody has looked at it. Not who wrote it down, unless there is nobody else. */
    public function answer(string $month, string $target, string $words, Centre $centre, StaffMember $by): void
    {
        $this->months->alone();
        $country = Country::of($centre->country);

        foreach ($this->parts($month, $centre) as $p) {
            foreach ($p['items'] as $i) {
                if ($i['target'] !== $target) {
                    continue;
                }

                $p['key'] !== 'sums' || throw new Refusal('Words do not help here. Call our help.');
                $i['answer'] === null || throw new Refusal('Somebody has looked at it already.');
                $i['who'] !== $by->id || $this->alone($by) || throw new Refusal('Somebody else has to look at what you wrote down.');
                MoneyAnswer::create(['about' => $p['key'], 'target' => $target, 'cents' => $i['cents'], 'words' => $words, 'made_by' => $by->id]);
                $this->log->centre($by, 'money.looked', ['what' => $i['title'], 'amount' => Money::text((int) abs($i['cents']), $country->sign), 'why' => $words]);

                return;
            }
        }

        throw new Refusal('This is solved already. Nothing is left to do.');
    }

    public function takeBack(string $id, StaffMember $by): void
    {
        $this->months->alone();
        $answer = MoneyAnswer::query()->whereNull('over_at')->findOrFail($id);
        $answer->update(['over_at' => now(), 'over_by' => $by->id]);
        $this->log->centre($by, 'money.again', ['why' => $answer->words]);
    }

    /** @return list<list<string>> For the accountant. Numbers of bills, no names of patients */
    public function table(string $month, Centre $centre, StaffMember $me): array
    {
        $page = $this->page($month, $centre, $me);
        $currency = Country::of($centre->country)->currency;
        $rows = [[$centre->name, 'Money check', $page['title'], $page['open'] === 0 ? 'Everything fits' : "{$page['open']} open"], ['Amounts in', $currency, 'Until', $page['until']], [], ['Way', 'Written down', 'Counted or seen at the bank', 'Not yet']];

        foreach ($page['ways'] as $w) {
            $rows[] = [$w['name'], Table::money($w['cents']), Table::money($w['seen']), Table::money($w['cents'] - $w['seen'])];
        }

        $rows = [...$rows, [], ['Part', 'Day', 'What', 'Amount', 'Who', 'Next step', 'Looked at by', 'Words']];

        foreach ($page['parts'] as $p) {
            foreach ($p['items'] as $i) {
                $rows[] = [$p['title'], $i['day'], $i['title'], Table::money($i['cents']), $i['name'], $i['next'], $i['answer']['by'] ?? '', $i['answer']['words'] ?? ''];
            }

            $p['more'] === 0 || $rows[] = [$p['title'], '', "{$p['more']} more, not in this list", Table::money($p['moreCents']), '', '', '', ''];
        }

        foreach ($page['sums'] as $s) {
            $rows[] = ['The sums', '', $s['title'], '', '', $s['wrong'] === 0 ? "Right, {$s['n']} looked at" : "{$s['wrong']} wrong", '', ''];
        }

        return $rows;
    }

    /**
     * @param  ?list<array{key: string, title: string, n: int, wrong: int}>  $sums
     * @return list<array{key: string, title: string, what: string, state: string, open: int, more: int, moreCents: int, items: list<array<string, mixed>>}>
     */
    private function parts(string $month, Centre $centre, ?array $sums = null): array
    {
        $found = $this->finder->of($month, $centre, Country::of($centre->country), $sums);
        $targets = array_merge(...array_map(fn (array $f): array => array_column($f['items'], 'target'), array_values($found)));
        $answers = MoneyAnswer::query()->whereNull('over_at')->whereIn('target', $targets)->get()->keyBy(fn (MoneyAnswer $a): string => "{$a->about}|{$a->target}|{$a->cents}");
        $names = ($answers->isEmpty() ? collect() : StaffMember::query()->whereKey($answers->pluck('made_by'))->get())->mapWithKeys(fn (StaffMember $m): array => [$m->id => $m->name]);

        return array_map(function (array $rule) use ($found, $answers, $names): array {
            $f = $found[$rule['key']];
            $items = array_map(function (array $i) use ($rule, $answers, $names): array {
                $a = $answers->get("{$rule['key']}|{$i['target']}|{$i['cents']}");

                return [...$i, 'answer' => $a === null ? null : ['id' => $a->id, 'by' => $names[$a->made_by] ?? '', 'words' => $a->words, 'day' => $a->created_at->toDateString()]];
            }, $f['items']);
            $open = array_filter($items, fn (array $i): bool => $i['answer'] === null);

            return [...$rule, 'items' => $items, 'more' => $f['more'], 'moreCents' => $f['moreCents'], 'open' => count($open) + $f['more'], 'state' => match (true) {
                $open === [] && $f['more'] === 0 => 'ok', $f['more'] > 0 || in_array(true, array_column($open, 'hard'), true) => 'wrong', default => 'look',
            }];
        }, $this->rules->checks);
    }

    /** @param  list<array<string, mixed>>  $parts */
    private function count(array $parts): int
    {
        return (int) array_sum(array_column($parts, 'open'));
    }

    /** Nobody else in this centre could look at it, as in a practice of one doctor. */
    private function alone(StaffMember $me): bool
    {
        return ! StaffMember::query()->where('status', 'active')->whereKeyNot($me->id)->get()->contains(fn (StaffMember $m): bool => $m->may(Ability::SeeFinance));
    }

    /**
     * Cash is seen when its drawer is finished. Everything else is seen when a line of the bank shows it, or when the day of a local way to pay was compared.
     *
     * @return list<array{name: string, cents: int, seen: int}>
     */
    private function ways(string $month, string $end): array
    {
        $done = Drawer::query()->where('state', 'agreed')->select('id');
        $of = fn (bool $seen): array => Payment::query()->whereBetween('day', [$month, $end])
            ->when($seen, fn ($q) => $q->where(fn ($w) => $w->where(fn ($c) => $c->where('way', PayWay::Cash)->whereIn('drawer_id', $done))->orWhere(fn ($b) => $b->where('way', '<>', PayWay::Cash)->where(fn ($s) => $s->whereIn('id', Matcher::seen())->orWhereIn('id', LocalPayment::compared())))))
            ->toBase()->selectRaw('way, sum(amount_cents) as cents')->groupBy('way')->pluck('cents', 'way')->all();
        [$all, $seen] = [$of(false), $of(true)];

        return array_map(fn (PayWay $w): array => ['name' => $w->label(), 'cents' => (int) ($all[$w->value] ?? 0), 'seen' => (int) ($seen[$w->value] ?? 0)], PayWay::cases());
    }

    /**
     * Days on which every drawer had exactly what should be in it, the newest first, until the first that had not.
     *
     * @return array{inRow: int, goal: int, days: list<array{day: string, difference: int, right: bool}>}
     */
    private function exact(): array
    {
        $goal = $this->rules->check['exactDays'];
        $days = Drawer::query()->toBase()->whereNotNull('closed_day')->selectRaw("closed_day as day, coalesce(sum(counted_cents - coalesce(expected_cents, counted_cents)), 0) as difference, bool_and(state = 'agreed' and counted_cents = expected_cents) as fits")->groupBy('closed_day')->orderByDesc('closed_day')->limit(max($goal, 60))->get();
        $first = $days->search(fn (object $d): bool => ! $d->fits);

        return [
            'inRow' => $first === false ? $days->count() : (int) $first, 'goal' => $goal,
            'days' => array_values($days->take($goal)->reverse()->map(fn (object $d): array => ['day' => Carbon::parse((string) $d->day)->toDateString(), 'difference' => (int) $d->difference, 'right' => (bool) $d->fits])->all()),
        ];
    }
}
