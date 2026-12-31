<?php

declare(strict_types=1);

namespace App\Hosting;

use App\Country\Country;
use App\Watch\Cell;
use App\Watch\Eyes;
use Illuminate\Support\Facades\DB;

/** From one cell to ten: how many cells so many centres need, and what one centre then costs. It counts on from what this cell needs, and says so. */
final readonly class CellGrowth
{
    /** The steps of the chart. The last one is the aim of the owner. */
    public const array STEPS = [100, 500, 1_000, 2_500, 5_000, 10_000, 25_000, 50_000, 100_000];

    public function __construct(private RoomReport $room, private HostingRules $rules) {}

    /** @return array<string, mixed> */
    public function page(int $to): array
    {
        $m = $this->room->model();
        // Also when a machine could take more: when a cell breaks, not more centres than this stand still.
        $m['fits'] = min($m['fits'], $this->rules->cellMost);
        $at = fn (int $centres): array => self::at($centres, $m['fits'], $m['fixed'], $m['use']);
        $cells = $this->cells();

        return ['to' => $to, 'steps' => self::STEPS, 'full' => $this->rules->full, 'fits' => $m['fits'], 'now' => ['cells' => count($cells), 'centres' => array_sum(array_column($cells, 'used'))], 'perWeek' => $m['perWeek'],
            'aim' => $m['use'] === null ? ['cells' => (int) ceil($to / max(1, $m['fits'])), 'month' => null, 'perCentre' => null] : $at($to), 'missing' => $m['missing'], 'measured' => $m['centres'], 'income' => $m['income'],
            'chart' => $m['use'] === null ? null : array_map(fn (int $n): int => $at($n)['perCentre'], self::STEPS), 'cells' => $cells];
    }

    /**
     * Each cell costs the same whether it is full or not. So one centre more than fits costs a whole new cell.
     *
     * @return array{cells: int, month: int, perCentre: int}
     */
    public static function at(int $centres, int $fits, float $fixed, ?float $use): array
    {
        $cells = (int) ceil($centres / max(1, $fits));
        $month = $cells * $fixed + $centres * ($use ?? 0.0);

        return ['cells' => $cells, 'month' => (int) round($month), 'perCentre' => (int) round($month / max(1, $centres))];
    }

    /** @return list<array{name: string, title: string, used: int, room: int, test: bool, bill: ?int, perCentre: ?int}> With the bills of last month, as typed in */
    private function cells(): array
    {
        $month = Country::here()->today()->startOfMonth()->subMonthNoOverflow()->toDateString();
        $bills = DB::table('cost_charges')->where('month', $month)->where('cell', '<>', '')->groupBy('cell')->selectRaw('cell, sum(cents)::bigint as cents')->pluck('cents', 'cell');
        $row = function (string $name, string $title, int $used, int $room, bool $test) use ($bills): array {
            $bill = isset($bills[$name]) ? (int) $bills[$name] : null;

            return ['name' => $name, 'title' => $title, 'used' => $used, 'room' => $room, 'test' => $test, 'bill' => $bill, 'perCentre' => $bill === null || $used < 1 ? null : (int) round($bill / $used)];
        };
        $me = config()->string('platform.cell');

        return [$row($me, $me, Eyes::used(), config()->integer('platform.cell_room'), config()->boolean('platform.cell_test')),
            ...array_values(Cell::query()->whereNotNull('report')->orderBy('name')->get()->map(fn (Cell $c): array => $row($c->name, $c->title, (int) ($c->report['used'] ?? 0), (int) ($c->report['room'] ?? 0), (bool) ($c->report['test'] ?? false)))->all())];
    }
}
