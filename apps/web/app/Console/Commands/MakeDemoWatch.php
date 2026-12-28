<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Country\Country;
use App\Hosting\CellCost;
use App\Hosting\CellSize;
use App\Identity\Account;
use App\Identity\HqMember;
use App\Identity\Phone;
use App\Watch\Alarm;
use App\Watch\Cell;
use App\Watch\DutyWeek;
use App\Watch\Eyes;
use App\Watch\WatchRules;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** A made-up day of the person on call. */
#[Signature('demo:watch {phone : Phone of somebody of HQ} {second : Phone of another one} {--about= : A word of its own, so that two demos can stand side by side}')]
#[Description('Fill the pages On call and Cells on a test system')]
final class MakeDemoWatch extends Command
{
    public function handle(WatchRules $rules): int
    {
        if (app()->isProduction() || ! config()->boolean('platform.demo')) {
            $this->components->error('Only for test systems.');

            return self::FAILURE;
        }

        $find = fn (string $phone): ?HqMember => HqMember::query()->firstWhere('account_id', Account::forPhone(Phone::from($phone))->id);
        [$first, $second] = [$find((string) $this->argument('phone')), $find((string) $this->argument('second'))];

        if ($first === null || $second === null) {
            $this->components->error('Both phones need a place at HQ.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($rules, $first, $second): void {
            DB::select("select pg_advisory_xact_lock(hashtext('watch'))");
            $about = mb_substr((string) $this->option('about'), 0, 60);

            foreach (range(0, 4) as $n) {
                [$a, $b] = $n % 2 === 0 ? [$first, $second] : [$second, $first];
                $n < 4 && DutyWeek::query()->updateOrCreate(['start' => DutyWeek::current()->addWeeks($n)->toDateString()], ['first_id' => $a->id, 'second_id' => $b->id, 'by' => 'Demo']);
            }

            $rows = [];

            foreach (range(1, 1440) as $back) {
                $minute = now()->startOfMinute()->subMinutes($back);
                $hour = (int) $minute->copy()->setTimezone(Country::zone())->format('G');
                $pages = $hour < 6 ? 4 : ($hour < 8 || $hour > 17 ? 60 : 240 + 9 * ($back % 13));
                $rows[] = ['minute' => $minute, 'pages' => $pages, 'errors' => $back >= 400 && $back < 412 ? intdiv($pages, 12) + 1 : 0, 'slow' => intdiv($pages * ($hour === 9 ? 4 : 1), 100), 'sent' => intdiv($pages, 20), 'unsent' => 0];
            }

            array_map(fn (array $part) => DB::table('watch_minutes')->upsert($part, ['minute'], ['pages', 'errors', 'slow', 'sent', 'unsent']), array_chunk($rows, 500));

            $words = ['workers' => 'Alive', 'queue' => '3 waiting', 'jobs' => 'None', 'messages' => '0 of 214 messages did not go out', 'lines' => '21% in use', 'disk' => '64% free', 'apart' => 'All closed', 'backup' => 'Last one '.now()->format('j M').', 01:31', 'restore' => 'Tried this month', 'room' => '212 of 1 000 centres', 'errors' => '0 of 1 316 pages broke', 'slow' => '31 of 243 pages were slow'];
            DB::table('watch_checks')->upsert(array_map(fn (string $k): array => ['kind' => $k, 'about' => '', 'ok' => $k !== 'slow', 'words' => $words[$k], 'in_row' => 9, 'looked_at' => now()], array_values(array_intersect(array_keys($rules->kinds), array_keys($words)))), ['kind', 'about'], ['ok', 'words', 'in_row', 'looked_at']);

            $make = fn (string $kind, int $ago, ?HqMember $by, ?int $after, ?int $over, ?string $lesson): Alarm => Alarm::create(['kind' => $kind, 'about' => $about, 'level' => $rules->kinds[$kind]['level'], 'words' => ['slow' => '31 of 243 pages were slow', 'errors' => '61 of 812 pages broke', 'messages' => '19 of 44 messages did not go out', 'workers' => 'Last sign of life 6 min ago', 'queue' => '641 waiting'][$kind], 'step' => 1, 'called_at' => now()->subMinutes($ago),
                'taken_by' => $by?->id, 'taken_at' => $after === null ? null : now()->subMinutes($ago - $after), 'ended_at' => $over === null ? null : now()->subMinutes($ago - $over), 'lesson' => $lesson, 'created_at' => now()->subMinutes($ago)]);
            $open = Alarm::query()->where('about', $about)->whereNull('ended_at')->pluck('kind');
            $all = [
                ...($open->contains('slow') ? [] : [$make('slow', 6, null, null, null, null)]), $make('errors', 411, $first, 3, 14, null),
                $make('messages', 4 * 1440 + 90, $first, 5, 48, 'The SMS service had no money left. Finance pays each month now, and gets a letter at R500.'), $make('workers', 9 * 1440 + 400, $second, 12, 25, 'The workers did not start again after the update. The step is part of the tool now.'), $make('queue', 15 * 1440, $second, 35, 70, null),
            ];

            foreach ($all as $alarm) {
                DB::table('alarm_calls')->insert(['alarm_id' => $alarm->id, 'hq_member_id' => ($alarm->taken_by ?? $first->id), 'went_out' => true, 'created_at' => $alarm->created_at]);
                $alarm->taken_by !== null && DB::table('alarm_notes')->insert(['alarm_id' => $alarm->id, 'by' => $alarm->taken_by === $first->id ? $first->name : $second->name, 'words' => 'took it', 'created_at' => $alarm->taken_at]);
            }

            $print = substr(hash_hmac('sha256', 'the same key?', config()->string('platform.phone_index_key')), 0, 12);

            foreach ([['za-test', 'Test cell', true, 6, 1000, 0, '2027.2'], ['za-2', 'Cape Town 2', false, 834, 1000, 0, '2027.1']] as [$name, $title, $test, $used, $room, $alarms, $version]) {
                Cell::query()->updateOrCreate(['name' => $name], ['title' => $title, 'address' => "https://{$name}.example", 'secret' => bin2hex(random_bytes(32)), 'report' => ['version' => $version, 'test' => $test, 'ok' => true, 'alarms' => $alarms, 'used' => $used, 'room' => $room, 'print' => $print], 'said_at' => now(), 'seen_at' => now()]);
            }
            $this->room();
        });
        array_map(fn (string $beat): bool => Cache::put($beat, now()->getTimestamp(), 3600), ['beat:timer', 'beat:workers']);
        $this->components->info('The person on call has a day to look at.');

        return self::SUCCESS;
    }

    /** The page Room and cost. Prices, sizes and times are invented, and say so. */
    private function room(): void
    {
        if (DB::table('hosting_numbers')->doesntExist()) {
            foreach (['servers' => 420_000, 'workers' => 140_000, 'database' => 610_000, 'memory' => 95_000, 'other' => 180_000, 'db_gb' => 280, 'messages' => 2_500, 'pages' => 60, 'disk_gb' => 200] as $key => $value) {
                DB::table('hosting_numbers')->insert(['key' => $key, 'value' => $value, 'source' => 'Invented for this demo', 'by' => 'Demo', 'created_at' => now()]);
            }
        }

        $gb = CellCost::GB;
        // As many as there really are, so that the page fits together.
        $size = max(1.0, Eyes::used() / 212);
        $all = [['solo-gp', 128, 900, 6], ['centre', 71, 3_400, 42], ['hospital', 9, 14_000, 260], ['diagnostics', 4, 6_000, 90]];

        foreach (range(59, 0) as $ago) {
            $part = 1 - $ago / 150;
            $packages = [];

            foreach ($all as [$key, $many, $patients, $messages]) {
                $n = max(1, (int) round($many * $size * $part));
                $packages[$key] = ['centres' => $n, 'patients' => $n * $patients, 'messages' => $n * $messages];
            }

            CellSize::query()->updateOrCreate(['day' => Country::here()->today()->subDays($ago)->toDateString()], ['centres' => array_sum(array_column($packages, 'centres')), 'database_bytes' => (int) (38 * $gb * $part * $part), 'file_bytes' => (int) (61 * $gb * $part * $part), 'messages' => array_sum(array_column($packages, 'messages')) + 9_000, 'packages' => $packages,
                'tables' => [['name' => 'bills', 'bytes' => 7 * $gb], ['name' => 'activities', 'bytes' => 6 * $gb], ['name' => 'visits', 'bytes' => 5 * $gb], ['name' => 'messages', 'bytes' => 3 * $gb], ['name' => 'patients', 'bytes' => 2 * $gb]]]);
        }

        foreach ([['watch:look', 1, 1_400, 3_100], ['claims:carry', 5, 21_000, 48_000], ['results:watch', 5, 9_000, 17_000], ['notes:clean', 15, 6_000, 11_000], ['visits:remind', 60, 34_000, 71_000], ['backup:make', 0, 610_000, 840_000]] as [$job, $every, $usual, $longest]) {
            DB::table('job_times')->upsert([['day' => Country::here()->today()->toDateString(), 'job' => $job, 'every' => $every, 'runs' => 20, 'failed' => 0, 'total_ms' => 20 * $usual, 'longest_ms' => $longest]], ['day', 'job'], ['every', 'runs', 'failed', 'total_ms', 'longest_ms']);
        }
    }
}
