<?php

declare(strict_types=1);

namespace App\Hosting;

use App\Activity\ActivityLog;
use App\Country\Country;
use App\Identity\HqMember;
use App\Prices\Money;
use App\Refusal;
use App\Watch\Cell;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * What the cells may cost in a month, and the bills that people type in. It says when it gets too much. It never switches anything off.
 *
 * @phpstan-type CostRow array{cell: string, title: string, limit: ?int, source: string, by: string, on: ?string, charged: int, before: int, share: ?int, counted: ?int, complete: bool, state: 'none'|'good'|'near'|'over'}
 */
final readonly class CostDesk
{
    public function __construct(private HostingRules $rules, private RoomReport $room, private ActivityLog $log) {}

    /** @return array<string, mixed> */
    public function page(bool $limits): array
    {
        $months = array_map(fn (int $back): Carbon => $this->month()->copy()->subMonthsNoOverflow($back), range($this->rules->costMonths - 1, 0));
        $sums = DB::table('cost_charges')->where('month', '>=', $months[0]->toDateString())->groupBy('month')->selectRaw('month, sum(cents)::bigint as cents')->pluck('cents', 'month');
        $undone = DB::table('cost_charges')->whereNotNull('undoes_id')->pluck('undoes_id')->flip();
        $names = $this->names();

        return [
            'month' => $this->month()->format('F Y'), 'warn' => $this->rules->costWarn, 'maySet' => $limits, 'rows' => $this->rows(),
            'months' => ['labels' => array_map(fn (Carbon $m): string => $m->format('M'), $months), 'values' => array_map(fn (Carbon $m): int => (int) ($sums[$m->toDateString()] ?? 0), $months)],
            'choices' => array_map(fn (Carbon $m): array => ['key' => $m->format('Y-m'), 'title' => $m->format('F Y')], array_reverse($months)),
            'lines' => array_values(DB::table('cost_charges')->orderByDesc('id')->limit(12)->get()->map(fn (object $c): array => [
                'id' => (int) $c->id, 'cell' => $c->cell === '' ? 'All cells' : ($names[$c->cell] ?? $c->cell), 'month' => Carbon::parse($c->month)->format('F Y'), 'cents' => (int) $c->cents, 'source' => $c->source, 'by' => $c->by, 'on' => $this->day($c->created_at), 'gone' => $undone->has($c->id), 'back' => $c->undoes_id !== null,
            ])->all()),
        ];
    }

    /** @return array{bad: list<string>, losing: list<string>} Without amounts, for the person on call */
    public function looks(): array
    {
        $bad = [];

        foreach ($this->rows() as $r) {
            $name = $r['cell'] === '' ? 'All cells' : $r['title'];

            if ($r['limit'] === null) {
                continue;
            }

            if ($r['share'] >= $this->rules->costWarn) {
                $bad[] = "{$name}: {$r['share']} percent of this month";
            } elseif ($r['before'] > $r['limit']) {
                // Bills come after the end of the month.
                $bad[] = "{$name}: last month was over it";
            } elseif ($r['counted'] !== null && $r['counted'] > $r['limit']) {
                $bad[] = "{$name}: as we count, this month goes over it";
            }
        }

        return ['bad' => $bad, 'losing' => $this->room->counted()['losing']];
    }

    public function limit(string $cell, ?int $cents, string $source, HqMember $by): void
    {
        $this->known($cell);
        $cents === null && ! isset($this->limits()[$cell]) && throw new Refusal('There is no limit yet.');
        DB::transaction(function () use ($cell, $cents, $source, $by): void {
            DB::table('cost_limits')->insert(['cell' => $cell, 'cents' => $cents, 'source' => $source, 'by' => $by->name, 'created_at' => now()]);
            $this->log->hq($by, 'cost.limit', ['cell' => $cell === '' ? 'all' : $cell, 'value' => $cents === null ? 'none' : Money::text($cents)]);
        });
        Cache::forget('cell:costs');
    }

    public function charge(string $cell, string $month, int $cents, string $source, string $key, HqMember $by): void
    {
        $this->known($cell);
        DB::transaction(function () use ($cell, $month, $cents, $source, $key, $by): void {
            // Tapped twice, or sent twice by a bad line: one bill.
            if (DB::table('cost_charges')->insertOrIgnore(['cell' => $cell, 'month' => "{$month}-01", 'cents' => $cents, 'source' => $source, 'key' => $key, 'by' => $by->name, 'created_at' => now()]) === 1) {
                $this->log->hq($by, 'cost.charge', ['cell' => $cell === '' ? 'all' : $cell, 'value' => Money::text($cents), 'month' => $month]);
            }
        });
        Cache::forget('cell:costs');
    }

    /** A wrong line stays. Beside it stands the same amount below zero. */
    public function takeBack(int $id, string $why, HqMember $by): void
    {
        DB::transaction(function () use ($id, $why, $by): void {
            $line = DB::table('cost_charges')->where('id', $id)->whereNull('undoes_id')->first() ?? abort(404);
            $new = DB::table('cost_charges')->insertOrIgnore(['cell' => $line->cell, 'month' => $line->month, 'cents' => -(int) $line->cents, 'source' => $why, 'key' => (string) str()->uuid(), 'undoes_id' => $id, 'by' => $by->name, 'created_at' => now()]);
            $new === 1 || throw new Refusal('This line is taken back already.');
            $this->log->hq($by, 'cost.back', ['value' => Money::text((int) $line->cents), 'why' => $why]);
        });
        Cache::forget('cell:costs');
    }

    /** @return non-empty-list<CostRow> All cells together first */
    private function rows(): array
    {
        $limits = $this->limits();
        [$now, $before] = [$this->sums($this->month()), $this->sums($this->month()->copy()->subMonthNoOverflow())];
        $counted = $this->room->counted();
        $names = ['' => 'All cells together', ...$this->names()];

        return array_map(function (string $cell) use ($names, $limits, $now, $before, $counted): array {
            $limit = isset($limits[$cell]) ? (int) $limits[$cell]->cents : null;
            $of = fn (array $sums): int => $cell === '' ? (int) array_sum($sums) : ($sums[$cell] ?? 0);
            $mine = $cell === config()->string('platform.cell') || ($cell === '' && count($names) === 2);
            $share = $limit === null ? null : (int) floor(100 * $of($now) / $limit);
            $month = $mine ? $counted['month'] : null;

            return [
                'cell' => $cell, 'title' => $names[$cell], 'limit' => $limit, 'source' => $limits[$cell]->source ?? '', 'by' => $limits[$cell]->by ?? '', 'on' => isset($limits[$cell]) ? $this->day($limits[$cell]->created_at) : null,
                'charged' => $of($now), 'before' => $of($before), 'share' => $share, 'counted' => $month, 'complete' => $counted['complete'],
                'state' => match (true) {
                    $limit === null => 'none', $share >= 100 || $of($before) > $limit => 'over', $share >= $this->rules->costWarn || ($month ?? 0) > $limit => 'near', default => 'good'
                },
            ];
        }, array_map(strval(...), array_keys($names)));
    }

    /** @return array<string, string> This cell first */
    private function names(): array
    {
        $me = config()->string('platform.cell');

        return [$me => $me, ...Cell::query()->orderBy('name')->pluck('title', 'name')->all()];
    }

    private function known(string $cell): void
    {
        $cell === '' || isset($this->names()[$cell]) || throw new Refusal('There is no such cell on the list.');
    }

    /** @return array<string, object{cell: string, cents: int, source: string, by: string, created_at: string}> */
    private function limits(): array
    {
        /** @var array<string, object{cell: string, cents: int, source: string, by: string, created_at: string}> */
        return DB::table('cost_limits')->whereIn('id', DB::table('cost_limits')->groupBy('cell')->selectRaw('max(id)'))->whereNotNull('cents')->get()->keyBy('cell')->all();
    }

    /** @return array<string, int> */
    private function sums(Carbon $month): array
    {
        return DB::table('cost_charges')->where('month', $month->toDateString())->groupBy('cell')->selectRaw('cell, sum(cents)::bigint as cents')->pluck('cents', 'cell')->map(fn (mixed $c): int => (int) $c)->all();
    }

    private function month(): Carbon
    {
        return Country::here()->today()->startOfMonth();
    }

    private function day(string $at): string
    {
        return Carbon::parse($at)->setTimezone(Country::zone())->toDateString();
    }
}
