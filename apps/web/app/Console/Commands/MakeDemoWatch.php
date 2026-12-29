<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Centres\Centre;
use App\Country\Country;
use App\Demo\DemoTestWords;
use App\Hosting\CellCost;
use App\Hosting\CellSize;
use App\Identity\Account;
use App\Identity\HqMember;
use App\Identity\Phone;
use App\TestWords\TestWordDesk;
use App\TestWords\WordReader;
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

            $words = ['board' => '0 of 38 broke or were slow', 'second' => 'It could take over', 'duty' => 'Two people are planned', 'reach' => 'Somebody has answered', 'workers' => 'Alive', 'queue' => '3 waiting', 'jobs' => 'None', 'messages' => '0 of 214 messages did not go out', 'lines' => '21% in use', 'disk' => '64% free', 'apart' => 'All closed', 'backup' => 'Last one '.now()->format('j M').', 01:31', 'restore' => 'Tried this month', 'counts' => 'Counted', 'claims' => 'Inside the limits', 'cost' => 'Inside what HQ allows', 'price' => 'No package costs more than it brings', 'room' => '212 of 1 000 centres', 'errors' => '0 of 1 316 pages broke', 'slow' => '31 of 243 pages were slow'];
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

            foreach ([['za-test', 'Test cell', true, 6, 1000, 0, '2027.2', 140, true], ['za-2', 'Cape Town 2', false, 834, 1000, 0, '2027.1', 9, true], ['za-3', 'Durban 1', false, 12, 1000, 0, '2027.2', 82, true]] as [$name, $title, $test, $used, $room, $alarms, $version, $weeks, $setup]) {
                Cell::query()->updateOrCreate(['name' => $name], ['title' => $title, 'address' => "https://{$name}.example", 'secret' => bin2hex(random_bytes(32)), 'report' => ['version' => $version, 'test' => $test, 'ok' => true, 'alarms' => $alarms, 'used' => $used, 'room' => $room, 'country' => Country::here()->code, 'place' => 'Invented', 'backup' => now()->subHours(5)->getTimestamp(), 'weeks' => $weeks, 'setup' => $setup, 'only' => null, 'print' => $print], 'said_at' => now(), 'seen_at' => now()]);
            }
            // A group of hospitals that is alone in its cell.
            Cell::query()->updateOrCreate(['name' => 'za-m'], ['title' => 'Mountain Hospitals', 'address' => 'https://za-m.example', 'secret' => bin2hex(random_bytes(32)), 'report' => ['version' => '2027.2', 'test' => false, 'ok' => true, 'alarms' => 0, 'used' => 3, 'room' => 50, 'country' => Country::here()->code, 'place' => 'Invented', 'backup' => now()->subHours(4)->getTimestamp(), 'weeks' => 520, 'setup' => true, 'only' => 'Mountain Hospitals', 'print' => $print], 'said_at' => now(), 'seen_at' => now()]);
            $this->room();
            $this->costs($first->name);
            $this->results();
        });
        array_map(fn (string $beat): bool => Cache::put($beat, now()->getTimestamp(), 3600), ['beat:timer', 'beat:workers']);
        $this->components->info('The person on call has a day to look at.');

        return self::SUCCESS;
    }

    /** The page Results. Every number is invented, and no patient stands behind one. */
    private function results(): void
    {
        WordReader::query()->exists() || app(DemoTestWords::class)->texts();
        app(DemoTestWords::class)->better();
        $texts = app(TestWordDesk::class)->all();
        $now = now();

        if (DB::table('result_limits')->doesntExist()) {
            foreach (['call' => 5, 'read' => 15, 'open' => 25, 'wait' => 10] as $key => $value) {
                DB::table('result_limits')->insert(['key' => $key, 'value' => $value, 'source' => 'Invented for this demo', 'by' => 'Demo', 'created_at' => $now]);
            }
        }

        DB::table('result_looks')->upsert([['day' => Country::here()->today()->toDateString(), 'counted_at' => $now, 'numbers' => json_encode(['call' => ['centres' => 31, 'of' => 96, 'bad' => 2], 'read' => ['centres' => 58, 'of' => 2_140, 'bad' => 171], 'open' => ['centres' => 44, 'of' => 1_310, 'bad' => 262], 'wait' => ['centres' => 27, 'of' => 118, 'bad' => 17], 'stuck' => ['centres' => 38, 'of' => 1_020, 'bad' => 31]])]], ['day'], ['numbers', 'counted_at']);
        $monday = Country::here()->today()->startOfWeek();
        DB::table('result_weeks')->where('week', '>=', $monday->copy()->subWeeks(7)->toDateString())->delete();
        $old = DB::table('test_text_reads')->where(['text_key' => 'sodium', 'answer' => 'yes'])->orderBy('created_at')->value('mark');

        foreach (range(7, 0) as $ago) {
            $week = $monday->copy()->subWeeks($ago)->toDateString();
            $size = 9 - $ago;
            $add = fn (string $key, string $mark, int $shown, int $asked, array $waits = [0, 0, 0, 0]) => DB::table('result_weeks')->insert(['week' => $week, 'text_key' => $key, 'mark' => $mark, 'centres' => 6 * $size, 'shown' => $shown, 'opened' => (int) ($shown * 0.82), 'asked' => $asked, 'waits' => json_encode($waits), 'counted_at' => $now]);
            $add('all', '', 74 * $size, 6 * $size, [2 * $size, 3 * $size, $size, intdiv($size, 3)]);

            foreach (['egfr' => 7, 'creatinine' => 9, 'platelets' => 6, 'sugar' => 14, 'sodium' => 9, 'troponin' => 2] as $key => $many) {
                $add($key, $key === 'sodium' && $ago > 2 ? (string) $old : $texts[$key]['mark'], $many * $size, intdiv($many * $size, 12));
            }
        }

        // The newest centres. What they miss is made up.
        $some = [['no_own'], [], ['one_only', 'no_words'], [], ['no_doctor'], [], ['no_parts'], ['no_words']];

        foreach (Centre::query()->where('status', 'active')->whereNull('practice_of')->latest()->limit(40)->pluck('id')->values() as $i => $id) {
            DB::table('result_needs')->upsert([['for_centre_id' => $id, 'needs' => json_encode($some[$i % count($some)]), 'counted_at' => $now]], ['for_centre_id'], ['needs', 'counted_at']);
        }
    }

    /** Limits, bills and the steps to the third cell. All of it is invented. */
    private function costs(string $name): void
    {
        $base = ['source' => 'Invented for this demo', 'by' => 'Demo', 'created_at' => now()];

        if (DB::table('cost_limits')->doesntExist()) {
            foreach (['' => 7_000_000, config()->string('platform.cell') => 2_600_000, 'za-2' => 1_800_000, 'za-3' => 1_600_000] as $cell => $cents) {
                DB::table('cost_limits')->insert(['cell' => $cell, 'cents' => $cents, ...$base]);
            }
        }

        if (DB::table('cost_charges')->doesntExist()) {
            foreach (range(5, 0) as $ago) {
                $month = Country::here()->today()->startOfMonth()->subMonthsNoOverflow($ago)->toDateString();

                foreach ([[config()->string('platform.cell'), 1_790_000 - 60_000 * $ago], ['za-2', 1_490_000 - 60_000 * $ago], ['za-3', $ago > 1 ? 0 : 610_000 - 200_000 * $ago]] as [$cell, $cents]) {
                    $cents > 0 && DB::table('cost_charges')->insert(['cell' => $cell, 'month' => $month, 'cents' => $cents, 'key' => (string) str()->uuid(), ...$base]);
                }
            }
        }

        if (DB::table('cell_marks')->where('cell', 'za-3')->doesntExist()) {
            foreach (['servers' => 'Ordered and running, offer number 12', 'address' => 'The address answers with https', 'safe' => 'Both keys typed in by two people', 'restore' => 'Put back on the closed server, all good'] as $step => $words) {
                DB::table('cell_marks')->insert(['cell' => 'za-3', 'step' => $step, 'done' => true, 'words' => $words, 'by' => $name, 'created_at' => now()]);
            }
        }

        DB::table('cell_setup_runs')->where('try', true)->exists() || DB::table('cell_setup_runs')->insert(['cell' => 'try-demo', 'try' => true, 'ok' => true, 'version' => '2027.2', 'seconds' => 14, 'steps' => '[]', 'created_at' => now()->subDays(2)]);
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
