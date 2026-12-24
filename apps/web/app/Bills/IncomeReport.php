<?php

declare(strict_types=1);

namespace App\Bills;

use App\Centres\StaffMember;
use App\Country\Country;
use App\Diary\Visit;
use App\Diary\VisitState;
use App\Prices\Service;
use Illuminate\Support\Facades\DB;

/**
 * The money of the centre in one look. "Received" is what came in, "billed" is what was asked for: two numbers that never get mixed.
 * Everything is added up from bills and payments, which cannot be changed.
 */
final readonly class IncomeReport
{
    private const string OPEN = 'b.total_cents + coalesce(c.total_cents, 0) - coalesce((select sum(p.amount_cents) from payments p where p.bill_id = b.id), 0)';

    /** @return array<string, mixed> */
    public function page(Country $country, string $key): array
    {
        $period = Period::of($key, $country);
        $names = StaffMember::query()->get()->mapWithKeys(fn (StaffMember $m): array => [$m->id => $m->name]);
        $visits = fn (array $days): int => Visit::query()->where('state', VisitState::Done)->whereRaw('(starts_at at time zone ?)::date between ? and ?', [$country->timezone, ...$days])->count();

        return [
            'period' => $period->key, 'before' => $period->before, 'from' => $period->days()[0], 'to' => $period->days()[1],
            'received' => $this->pair($this->received($period->days()), $this->received($period->daysBefore())),
            'billed' => $this->pair($this->billed($period->days()), $this->billed($period->daysBefore())),
            'visits' => $this->pair($visits($period->days()), $visits($period->daysBefore())),
            'ways' => $this->ways($period->days()),
            'doctors' => $this->rows(DB::table('payments as p')->join('bills as b', 'b.id', '=', 'p.bill_id')->whereBetween('p.day', $period->days())->selectRaw('b.staff_member_id as id, sum(p.amount_cents) as cents')->groupBy('b.staff_member_id')->pluck('cents', 'id')->all(), fn (string $id): string => $names[$id] ?? 'No doctor on the bill'),
            'services' => $this->services($period->days()),
            'line' => $this->line($period, $country),
            'open' => $this->open($country),
        ];
    }

    /** @param  array{string, string}  $days */
    private function received(array $days): int
    {
        return (int) Payment::query()->whereBetween('day', $days)->sum('amount_cents');
    }

    /** @param  array{string, string}  $days */
    private function billed(array $days): int
    {
        // A cancelled bill has a credit note below zero, so it takes itself out.
        return (int) Bill::query()->whereBetween('day', $days)->sum('total_cents');
    }

    /** @return array{now: int, before: int, percent: ?int} Percent is empty when there is nothing to compare with. */
    private function pair(int $now, int $before): array
    {
        return ['now' => $now, 'before' => $before, 'percent' => $before > 0 ? (int) round(100 * ($now - $before) / $before) : null];
    }

    /**
     * @param  array{string, string}  $days
     * @return list<array{name: string, value: int}>
     */
    private function ways(array $days): array
    {
        $found = Payment::query()->toBase()->whereBetween('day', $days)->selectRaw('way, sum(amount_cents) as cents')->groupBy('way')->pluck('cents', 'way');

        return array_map(fn (PayWay $w): array => ['name' => $w->label(), 'value' => (int) ($found[$w->value] ?? 0)], PayWay::cases());
    }

    /**
     * @param  array{string, string}  $days
     * @return list<array{name: string, value: int}>
     */
    private function services(array $days): array
    {
        $names = Service::query()->pluck('name', 'id');
        $sums = DB::table('bill_lines as l')->join('bills as b', 'b.id', '=', 'l.bill_id')->whereBetween('b.day', $days)->selectRaw('l.service_id as id, sum(l.amount_cents) as cents')->groupBy('l.service_id')->pluck('cents', 'id')->all();
        $rows = $this->rows($sums, fn (string $id): string => (string) ($names[$id] ?? 'Other'));
        $rest = array_sum(array_column(array_slice($rows, 6), 'value'));

        return [...array_slice($rows, 0, 6), ...($rest === 0 ? [] : [['name' => 'All others', 'value' => $rest]])];
    }

    /**
     * @param  array<array-key, mixed>  $sums
     * @param  callable(string): string  $name
     * @return list<array{name: string, value: int}>
     */
    private function rows(array $sums, callable $name): array
    {
        $rows = [];

        foreach ($sums as $id => $cents) {
            (int) $cents === 0 || $rows[] = ['name' => $name((string) $id), 'value' => (int) $cents];
        }

        usort($rows, fn (array $a, array $b): int => $b['value'] <=> $a['value']);

        return $rows;
    }

    /**
     * Received so far, day by day, next to the same days before. For one day: the last seven days.
     *
     * @return array{labels: list<string>, now: list<int>, before: ?list<int>}
     */
    private function line(Period $period, Country $country): array
    {
        $grows = $period->key !== 'day' && $period->from->notEqualTo($period->to);
        $from = $grows ? $period->from : $country->today()->subDays(6);
        $length = (int) $from->diffInDays($period->to) + 1;
        $labels = [];

        for ($i = 0; $i < $length; $i++) {
            $labels[] = $from->copy()->addDays($i)->format($period->key === 'month' && $grows ? 'j M' : 'D');
        }

        return ['labels' => $labels, 'now' => $this->perDay($from->toDateString(), $length, $grows), 'before' => $grows ? $this->perDay($period->beforeFrom->toDateString(), $length, true, $period->beforeTo->toDateString()) : null];
    }

    /** @return list<int> */
    private function perDay(string $from, int $length, bool $grows, ?string $until = null): array
    {
        $start = new \DateTimeImmutable($from);
        $end = $until ?? $start->modify('+'.($length - 1).' days')->format('Y-m-d');
        $found = Payment::query()->toBase()->whereBetween('day', [$from, $end])->selectRaw('day, sum(amount_cents) as cents')->groupBy('day')->pluck('cents', 'day');
        $values = [];
        $sum = 0;

        for ($i = 0; $i < $length; $i++) {
            $cents = (int) ($found[$start->modify("+{$i} days")->format('Y-m-d')] ?? 0);
            $sum += $cents;
            $values[] = $grows ? $sum : $cents;
        }

        return $values;
    }

    /** @return array{total: int, count: int, ages: list<array{name: string, value: int, note: string}>, payers: list<array{name: string, value: int}>, oldest: list<array{id: string, number: int, patient: string, day: string, days: int, open: int}>} */
    private function open(Country $country): array
    {
        $today = $country->today()->toDateString();
        $bills = DB::table('bills as b')->leftJoin('bills as c', 'c.corrects_id', '=', 'b.id')->whereNull('b.corrects_id')->whereRaw(self::OPEN.' > 0');
        $sums = (clone $bills)->selectRaw('least(3, greatest(0, (?::date - b.day - 1)) / 30) as age, b.payer, count(*) as n, sum('.self::OPEN.') as cents', [$today])->groupBy('age', 'b.payer')->get();
        $oldest = (clone $bills)->orderBy('b.day')->orderBy('b.number')->limit(5)->selectRaw('b.id, '.self::OPEN.' as cents')->pluck('cents', 'id');
        $files = Bill::query()->whereIn('id', $oldest->keys())->get()->keyBy('id');
        $ages = [];

        foreach (['Up to 30 days', '31 to 60 days', '61 to 90 days', 'Over 90 days'] as $i => $name) {
            $of = $sums->where('age', $i);
            $n = (int) $of->sum('n');
            $ages[] = ['name' => $name, 'value' => (int) $of->sum('cents'), 'note' => $n === 1 ? '1 bill' : "{$n} bills"];
        }

        return [
            'total' => (int) $sums->sum('cents'), 'count' => (int) $sums->sum('n'), 'ages' => $ages,
            'payers' => [['name' => 'Patients', 'value' => (int) $sums->where('payer', 'cash')->sum('cents')], ['name' => 'Medical aids', 'value' => (int) $sums->where('payer', 'medical_aid')->sum('cents')]],
            'oldest' => array_values($oldest->map(function (mixed $cents, string $id) use ($files, $today): array {
                $bill = $files->get($id) ?? throw new \LogicException('A bill is gone.');

                return ['id' => $id, 'number' => $bill->number, 'patient' => (string) $bill->details['patient'], 'day' => $bill->day, 'days' => (int) (new \DateTimeImmutable($bill->day))->diff(new \DateTimeImmutable($today))->days, 'open' => (int) $cents];
            })->all()),
        ];
    }
}
