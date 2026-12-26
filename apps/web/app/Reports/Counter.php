<?php

declare(strict_types=1);

namespace App\Reports;

use App\Centres\StaffMember;
use App\Country\Country;
use App\Machines\MachineLine;
use App\Messages\CentreMessage;
use App\Patients\Patient;
use App\Prices\Service;
use App\Security\CentreKeys;
use App\Shelf\ShelfMove;
use App\Tenancy\CentreContext;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Adds up. One line per group and patient comes from the database, so nobody is counted twice. Runs inside the centre. */
final class Counter
{
    /** @var array<string, string> Days of birth that were opened for one answer. See forget() */
    private array $born = [];

    private const array AGES = [65, 40, 18, 5, 0];

    public function __construct(private readonly ReportRules $rules, private readonly CentreKeys $keys, private readonly CentreContext $context) {}

    /**
     * @param  array{string, string}  $days
     * @param  ?string  $not  Everybody whom this filter leaves out, instead of whom it takes
     * @return array<string, Part> Per group, in the right order. Days, weeks and hours without anybody are there too
     */
    public function parts(Question $q, array $days, Country $country, ?string $not = null): array
    {
        $rows = $this->rows($q, $days, $country, $not);
        $ages = $q->split === 'age' || isset($q->filters['age']) ? $this->ages(clone $rows, $days[1]) : null;
        $parts = array_map(fn (): Part => new Part, array_flip($this->empty($q->split, $days, $country)));

        foreach ($rows->cursor() as $row) {
            $person = (string) ($row->person ?? '');
            $age = $ages === null ? '' : (string) ($ages[$person] ?? '');

            if (isset($q->filters['age']) && ($age === $q->filters['age']) === ($not === 'age')) {
                continue;
            }

            $key = $q->split === 'age' ? $age : (string) ($row->part ?? '');
            ($parts[$key] ??= new Part)->add($person, (int) $row->n, (int) $row->total);
        }

        return $parts;
    }

    /** After each answer. */
    public function forget(): void
    {
        $this->born = [];
    }

    /** @return array<string, string> Names for the groups, in words that a person reads */
    public function names(string $split, Country $country): array
    {
        return match ($split) {
            'service' => Service::query()->pluck('name', 'id')->map(fn (mixed $n): string => (string) $n)->all(),
            'person' => StaffMember::query()->get()->mapWithKeys(fn (StaffMember $m): array => [$m->id => $m->name])->all(),
            'weekday' => array_combine(['1', '2', '3', '4', '5', '6', '7'], ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday']),
            default => $this->rules->words($split),
        };
    }

    /**
     * @param  array{string, string}  $days
     */
    private function rows(Question $q, array $days, Country $country, ?string $not): Builder
    {
        $zone = $country->timezone;
        [$from, $to] = [Carbon::parse($days[0], $zone)->utc(), Carbon::parse($days[1], $zone)->addDay()->utc()];
        // So the text of the query is always the same, and nothing from outside can come into it.
        DB::select("select set_config('app.zone', ?, true)", [$zone]);

        [$rows, $when, $person, $count, $total] = match ($q->measure) {
            'new' => [$this->only(Patient::query()->toBase()->from('patients as p')->whereNull('p.merged_into'), 'p.created_at', $from, $to), "(p.created_at at time zone current_setting('app.zone'))", 'p.id', 'count(*)', '0'],
            'billed' => [$q->split === 'service' || isset($q->filters['service'])
                ? DB::table('bill_lines as l')->join('bills as b', 'b.id', '=', 'l.bill_id')->whereBetween('b.day', $days)
                : DB::table('bills as b')->whereBetween('b.day', $days), 'b.day', 'b.patient_id', 'count(*)', $q->split === 'service' || isset($q->filters['service']) ? 'sum(l.amount_cents)' : 'sum(b.total_cents)'],
            'received' => [DB::table('payments as m')->join('bills as b', 'b.id', '=', 'm.bill_id')->whereBetween('m.day', $days), 'm.day', 'b.patient_id', 'count(*)', 'sum(m.amount_cents)'],
            'messages' => [$this->only(CentreMessage::query()->toBase()->from('messages as t'), 't.created_at', $from, $to), "(t.created_at at time zone current_setting('app.zone'))", 'null', 'count(*)', '0'],
            'thrown' => [$this->only(ShelfMove::query()->toBase()->from('shelf_moves as t')->where('t.kind', 'waste'), 't.created_at', $from, $to), "(t.created_at at time zone current_setting('app.zone'))", 'null', 'count(*)', '0'],
            'stops' => [$this->only(MachineLine::query()->toBase()->from('machine_lines as t')->where('t.kind', 'out'), 't.created_at', $from, $to), "(t.created_at at time zone current_setting('app.zone'))", 'null', 'count(*)', '0'],
            // Steps that a person left out or that never began are not counted. What is still open is not in time.
            'inTime' => [DB::table('care_plan_steps as s')->whereBetween('s.late_on', $days)->where('s.late_on', '<', $country->today()->toDateString())->whereIn('s.state', ['open', 'done'])->whereRaw('s.late_on >= s.created_at::date'), 's.late_on', 's.patient_id', 'count(*)', 'count(*) filter (where s.done_on <= s.late_on)'],
            default => $this->visits($q->measure, $from, $to),
        };
        $joins = in_array($q->split, ['sex', 'payer'], true) || isset($q->filters['sex']) || isset($q->filters['payer']);
        $joins && $q->measure !== 'new' && $rows->join('patients as p', 'p.id', '=', $person);

        foreach (array_diff_key($q->filters, ['age' => 0]) as $split => $value) {
            // "Is distinct from" also counts who has nothing written there.
            $rows->whereRaw('('.$this->part($split, $q->measure, $when).')::text is '.($not === $split ? '' : 'not ').'distinct from ?', [$value]);
        }

        $part = $q->split === 'age' ? "''" : $this->part($q->split, $q->measure, $when);

        return $rows->selectRaw("({$part})::text as part, {$person}::text as person, {$count} as n, coalesce({$total}, 0)::bigint as total")->groupByRaw('1, 2');
    }

    /** @return array{Builder, literal-string, literal-string, literal-string, literal-string} */
    private function visits(string $measure, Carbon $from, Carbon $to): array
    {
        $rows = $this->only(DB::table('visits as v'), 'v.starts_at', $from, $to);
        [$count, $total] = ['count(*)', '0'];

        switch ($measure) {
            case 'missed':
                $rows->where('v.state', 'missed');
                break;
            case 'missedShare':
                $rows->whereIn('v.state', ['done', 'missed']);
                $total = "count(*) filter (where v.state = 'missed')";
                break;
            case 'wait':
                $rows->whereNotNull('v.arrived_at')->whereNotNull('v.inside_at');
                $total = 'sum(greatest(0, extract(epoch from v.inside_at - v.arrived_at)) / 60)';
                break;
            case 'inside':
                $rows->where('v.state', 'done')->whereNotNull('v.inside_at')->whereNotNull('v.done_at');
                $total = 'sum(greatest(0, extract(epoch from v.done_at - v.inside_at)) / 60)';
                break;
            default:
                $rows->where('v.state', 'done');
        }

        return [$rows, "(v.starts_at at time zone current_setting('app.zone'))", 'v.patient_id', $count, $total];
    }

    /**
     * @param  literal-string  $when
     * @return literal-string
     */
    private function part(string $split, string $measure, string $when): string
    {
        $bill = in_array($measure, ['billed', 'received'], true);

        return match ($split) {
            'day' => "to_char({$when}, 'YYYY-MM-DD')", 'week' => "to_char(date_trunc('week', {$when}), 'YYYY-MM-DD')", 'month' => "to_char({$when}, 'YYYY-MM')",
            'weekday' => "extract(isodow from {$when})::int", 'hour' => "extract(hour from {$when})::int",
            'how' => "case when v.walk_in then 'walk_in' when v.link_id is not null then 'online' else 'booked' end",
            'service' => $bill ? 'l.service_id' : 'v.service_id', 'person' => $bill ? 'b.staff_member_id' : 'v.staff_member_id',
            // Who pays a bill stands on the bill. It can be another one than in the file.
            'payer' => $bill ? 'b.payer' : 'p.payer', 'sex' => 'p.sex', 'way' => 'm.way', 'state' => "case t.state when 'sending' then 'waiting' else t.state end",
            default => throw new \LogicException("No such split: {$split}"),
        };
    }

    private function only(Builder $rows, string $column, Carbon $from, Carbon $to): Builder
    {
        return $rows->where($column, '>=', $from)->where($column, '<', $to);
    }

    /**
     * The day of birth is locked, so the database cannot group by it. It is opened here, for these patients, and forgotten again.
     *
     * @return array<string, int> The first year of the age group, per patient
     */
    private function ages(Builder $rows, string $on): array
    {
        $key = $this->keys->for($this->context->requireCentreId());
        $ages = [];

        foreach (DB::table('patients')->whereIn('id', DB::query()->fromSub($rows, 'r')->selectRaw('person::uuid'))->select(['id', 'birth_date'])->cursor() as $p) {
            $id = (string) $p->id;
            $born = $this->born[$id] ??= (string) json_decode($key->decryptString((string) $p->birth_date), true, flags: JSON_THROW_ON_ERROR);
            // "2027-11-30" and "1975-12-01": one year less when the birthday is still to come.
            $years = (int) substr($on, 0, 4) - (int) substr($born, 0, 4) - (substr($on, 5) < substr($born, 5) ? 1 : 0);
            $ages[$id] = array_find(self::AGES, fn (int $a): bool => $years >= $a) ?? 0;
        }

        return $ages;
    }

    /**
     * Groups that have a fixed order.
     *
     * @param  array{string, string}  $days
     * @return list<string>
     */
    private function empty(string $split, array $days, Country $country): array
    {
        [$from, $to] = [Carbon::parse($days[0]), Carbon::parse($days[1])];
        $keys = [];

        switch ($split) {
            case 'day':
                for ($d = $from->copy(); $d->lte($to); $d->addDay()) {
                    $keys[] = $d->toDateString();
                }

                break;
            case 'week':
                for ($d = $from->copy()->startOfWeek(); $d->lte($to); $d->addWeek()) {
                    $keys[] = $d->toDateString();
                }

                break;
            case 'month':
                for ($d = $from->copy()->startOfMonth(); $d->lte($to); $d->addMonth()) {
                    $keys[] = $d->format('Y-m');
                }

                break;
            case 'weekday':
                return ['1', '2', '3', '4', '5', '6', '7'];
            case 'hour':
                return array_map(strval(...), range(8, 16));
            case 'age':
                return ['0', '5', '18', '40', '65'];
        }

        return $keys;
    }
}
