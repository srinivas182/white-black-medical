<?php

declare(strict_types=1);

namespace App\Hosting;

use App\Country\Country;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Support\Facades\DB;
use Throwable;

/** How long the regular work takes. With more centres it takes longer, and one day it is not finished when it has to start again. */
final readonly class JobTimes
{
    public function __construct(private HostingRules $rules) {}

    /** After each regular work. Counting may never break the work. */
    public function ran(Event $task, float $seconds, bool $failed): void
    {
        $job = self::name((string) $task->command);

        if ($job === '') {
            return;
        }

        try {
            $ms = max(0, (int) round(1000 * $seconds));
            DB::statement('insert into job_times (day, job, every, runs, failed, total_ms, longest_ms) values (?, ?, ?, 1, ?, ?, ?) on conflict (day, job)
                do update set every = excluded.every, runs = job_times.runs + 1, failed = job_times.failed + excluded.failed, total_ms = job_times.total_ms + excluded.total_ms, longest_ms = greatest(job_times.longest_ms, excluded.longest_ms)',
                [Country::here()->today()->toDateString(), $job, self::every($task->expression), $failed ? 1 : 0, $ms, $ms]);
        } catch (Throwable) {
            return;
        }
    }

    public function forget(): void
    {
        DB::table('job_times')->where('day', '<', Country::here()->today()->subDays($this->rules->keepDays)->toDateString())->delete();
    }

    /**
     * The last days, the one that is nearest to its limit first.
     *
     * @return list<array{job: string, every: int, longest: int, usual: int, runs: int, failed: int, share: ?int}> Share: percent of the time until it starts again
     */
    public function rows(): array
    {
        $rows = DB::table('job_times')->where('day', '>', Country::here()->today()->subDays($this->rules->busyDays)->toDateString())
            ->groupBy('job')->selectRaw('job, (array_agg(every order by day desc))[1] as every, max(longest_ms) as longest, sum(total_ms) / greatest(sum(runs), 1) as usual, sum(runs) as runs, sum(failed) as failed')->get()
            ->map(fn (object $r): array => ['job' => (string) $r->job, 'every' => (int) $r->every, 'longest' => (int) $r->longest, 'usual' => (int) $r->usual, 'runs' => (int) $r->runs, 'failed' => (int) $r->failed, 'share' => (int) $r->every === 0 ? null : (int) ceil($r->longest / ($r->every * 600))]);

        return array_values($rows->sortBy(fn (array $r): array => [-($r['share'] ?? -1), -$r['longest'], $r['job']])->all());
    }

    /** "'/usr/bin/php' 'artisan' claims:carry --morning" is "claims:carry --morning". */
    public static function name(string $command): string
    {
        return mb_substr(preg_match("/artisan['\"]?\s+(.+)$/", $command, $found) === 1 ? trim($found[1]) : '', 0, 80);
    }

    /** Minutes between two starts, for the ways that our own timer uses. */
    public static function every(string $expression): int
    {
        [$minute, $hour] = [...explode(' ', $expression), '', ''];

        return match (true) {
            $minute === '*' => 1,
            preg_match('~^\*/(\d+)$~', $minute, $found) === 1 => (int) $found[1],
            $hour === '*' => 60,
            default => 0,
        };
    }
}
