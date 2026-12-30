<?php

declare(strict_types=1);

namespace App\Demo;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Monitors\Monitor;
use App\Monitors\MonitorDesk;
use App\Monitors\MonitorDoor;
use App\Monitors\MonitorLink;
use App\Theatre\TheatreCase;
use App\Theatre\TheatreLine;
use App\Updates\Update;
use App\Updates\Updates;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Monitors that never existed, and numbers that nobody measured. After DemoTheatre. */
final readonly class DemoMonitors
{
    public function __construct(private Updates $updates, private MonitorDesk $desk, private MonitorDoor $door) {}

    public function fill(Centre $centre, Country $country): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");
        $row = Update::query()->firstOrNew(['key' => MonitorDesk::UPDATE], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        $this->updates->forget();
        $people = StaffMember::query()->get();
        [$sleep, $nurse] = [$people->firstOrFail('name', 'Dr Ravi Pillay'), $people->firstOrFail('name', 'Sister Zodwa Khumalo')];
        $codes = array_map(fn (array $r): array => ['code' => $r[0], 'sign' => $r[1], 'unit' => $r[2]], [['EX-HR', 'pulse', '/min'], ['EX-SAT', 'oxygen', '%'], ['EX-SYS', 'upper', 'mmHg'], ['EX-DIA', 'lower', 'mmHg'], ['EX-CO2', 'carbon', 'mmHg'], ['EX-TEMP', 'warmth', '°C'], ['EX-LAMP', '', '']]);
        $make = function (string $name, string $place) use ($codes, $sleep): array {
            $m = $this->desk->save(null, ['name' => $name, 'place' => $place, 'serial' => 'EX-'.substr($name, -1), 'machine' => null], $sleep);
            $this->desk->codes($m->id, $codes, $sleep);

            return [$m->id, $this->desk->key($m->id, $sleep)];
        };
        [$one, $two, $three] = [$make('Monitor 1', 'Theatre 1'), $make('Monitor 2', 'Theatre 2'), $make('Monitor 3', 'Theatre 2')];

        $key = fn (): string => (string) str()->uuid();
        [$before, $now] = [Carbon::getTestNow(), Carbon::now()];
        $ids = $this->with($one[1], $centre);

        // The last days, each at its own time.
        foreach (TheatreCase::query()->whereNotNull('closed_at')->where('created_at', '>=', $now->copy()->subDays(13))->orderBy('created_at')->orderBy('id')->get() as $i => $c) {
            $link = MonitorLink::create(['key' => $key(), 'monitor_id' => $two[0], 'case_id' => $c->id, 'since' => $c->created_at->copy()->addMinutes($i), 'made_by' => $nurse->id, 'sure_by' => $nurse->id, 'sure_at' => $c->created_at->copy()->addMinutes($i + 2)]);
            Carbon::setTestNow($c->created_at->copy()->addMinutes(60 + $i));
            $this->with($two[1], $centre)(59, 0, $i % 3 === 0 ? [20, 30] : null);
            $link->end('out', $nurse);
        }

        Carbon::setTestNow($before);
        $here = TheatreCase::query()->whereNull('closed_at')->whereNull('off_at')->whereIn('id', TheatreLine::query()->where('moment', 'cut')->select('case_id'))->orderByDesc('created_at')->orderByDesc('id')->firstOrFail();
        MonitorLink::create(['key' => $key(), 'monitor_id' => $one[0], 'case_id' => $here->id, 'since' => now()->subMinutes(92), 'made_by' => $nurse->id, 'sure_by' => $nurse->id, 'sure_at' => now()->subMinutes(38)]);
        $ids(90, 0, [40, 48]);
        // A loose clip: made-up numbers that are too low, and a person says so.
        $at = fn (int $ago): string => now()->subMinutes($ago)->setTimezone($country->timezone)->format('Y-m-d H:i');
        $this->desk->type($here->id, ['pulse' => '76', 'upper' => '118', 'lower' => '71'], 'mmHg', $at(44), $key(), $centre, $nurse);
        $this->desk->wrong($here->id, 'oxygen', $at(63), $at(60), 'Example: the clip had fallen off', $key(), $centre, $nurse);
        // The third one has not been heard for a while.
        Monitor::query()->whereKey($three[0])->update(['beat_at' => now()->subHours(3)]);
        Monitor::query()->whereKey($two[0])->update(['beat_at' => now(), 'strange' => json_encode([['code' => 'EX-NEW', 'unit' => '/min', 'why' => 'code']])]);
    }

    /** @return list<array{code: string, value: string, unit: string}> Made up. They mean nothing */
    public static function made(int $ago): array
    {
        $wave = fn (float $middle, float $wide, float $slow): string => (string) round($middle + $wide * sin($ago / $slow) + $wide / 4 * sin($ago * 2.3), 0);
        $rows = [['code' => 'EX-HR', 'value' => $wave(74, 7, 13), 'unit' => '/min'], ['code' => 'EX-SAT', 'value' => $ago >= 60 && $ago <= 63 ? '61' : (string) (97 + $ago % 3), 'unit' => '%'], ['code' => 'EX-CO2', 'value' => $wave(36, 2, 9), 'unit' => 'mmHg']];

        return $ago % 5 !== 0 ? $rows : [...$rows, ['code' => 'EX-SYS', 'value' => $wave(118, 9, 17), 'unit' => 'mmHg'], ['code' => 'EX-DIA', 'value' => $wave(70, 6, 17), 'unit' => 'mmHg'], ['code' => 'EX-TEMP', 'value' => '36.'.(4 + $ago % 2), 'unit' => '°C']];
    }

    /** @return callable(int, int, ?array{0: int, 1: int}): void */
    private function with(string $key, Centre $centre): callable
    {
        return function (int $from, int $to, ?array $gap) use ($key, $centre): void {
            $said = [];

            for ($ago = $from; $ago >= $to; $ago--) {
                ($gap !== null && $ago > $gap[0] && $ago < $gap[1]) || $said[] = ['at' => now()->subMinutes($ago)->utc()->format('Y-m-d\TH:i:s.v\Z'), 'rows' => self::made($ago)];
            }

            $this->door->say($centre->id, $key, now()->utc()->format('Y-m-d\TH:i:s.v\Z'), $said);
        };
    }
}
