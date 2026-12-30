<?php

declare(strict_types=1);

namespace App\Watch;

use App\Backup\Backup;
use App\Centres\Centre;
use App\ClaimStart\ClaimStartRules;
use App\ClaimStart\ClaimWatch;
use App\Country\Country;
use App\Hosting\CostDesk;
use App\Hosting\HostingRules;
use App\Safety\NoticeReport;
use App\SecondSite\SiteReport;
use App\Tenancy\CentreSeparation;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Throwable;

/**
 * Looks at the program from inside. What stops the timer itself is seen by other cells and by a service outside, at /pulse.
 *
 * @phpstan-type Look array{kind: string, about: string, ok: bool, words: string}
 */
final readonly class Eyes
{
    public function __construct(private WatchRules $rules, private MinuteBook $book, private CentreSeparation $separation) {}

    /** @return list<Look> */
    public function look(): array
    {
        return [
            $this->ask('errors', fn (): array => $this->share('errors', 'errors', 'pages', 'pages broke')),
            $this->ask('slow', fn (): array => $this->share('slow', 'slow', 'pages', 'pages were slow')),
            $this->ask('messages', fn (): array => $this->share('messages', 'unsent', null, 'messages did not go out')),
            $this->ask('board', function (): array {
                $sum = $this->book->sum($this->rules->board['minutes']);

                return [$sum['board_bad'] < $this->rules->board['least'], $sum['board'] === 0 ? 'Nobody has opened them' : "{$sum['board_bad']} of {$sum['board']} broke or were slow"];
            }),
            $this->ask('second', fn (): array => app(SiteReport::class)->ready()),
            $this->ask('duty', function (): array {
                // Only when somebody could need help.
                $days = self::used() === 0 ? [] : [DutyWeek::current(), ...(now(Country::zone())->isoWeekday() >= 4 ? [DutyWeek::current()->addWeek()] : [])];
                $free = array_filter($days, fn (Carbon $d): bool => ! DutyWeek::query()->whereKey($d->toDateString())->whereNotNull('second_id')->exists());

                return [$free === [], $free === [] ? 'Two people are planned' : 'Two people are missing for the week of '.reset($free)->format('j M')];
            }),
            $this->ask('reach', function (): array {
                $yes = self::used() === 0 || Alarm::query()->where('kind', 'test')->where('taken_at', '>', now()->subDays($this->rules->reachDays))->exists();

                return [$yes, $yes ? 'Somebody has answered' : "Nobody has answered one in {$this->rules->reachDays} days"];
            }),
            $this->ask('workers', function (): array {
                $silent = self::silent('beat:workers');

                return [$silent !== null && $silent < $this->rules->silentMinutes, $silent === null ? 'No sign of life yet' : ($silent === 0 ? 'Alive' : "Last sign of life {$silent} min ago")];
            }),
            $this->ask('queue', function (): array {
                $waits = Queue::size();

                return [$waits <= $this->rules->queue, "{$waits} waiting"];
            }),
            $this->ask('jobs', function (): array {
                $broke = DB::table('failed_jobs')->where('failed_at', '>', now()->subHour())->count();

                return [$broke === 0, $broke === 0 ? 'None' : "{$broke} in the last hour"];
            }),
            $this->ask('lines', function (): array {
                $lines = DB::selectOne("select (select count(*) from pg_stat_activity)::int as used, current_setting('max_connections')::int as most");
                $share = intdiv(100 * $lines->used, $lines->most);

                return [$share < $this->rules->lines, "{$share}% in use"];
            }),
            $this->ask('disk', function (): array {
                $free = (int) floor(100 * (float) disk_free_space(storage_path()) / max(1.0, (float) disk_total_space(storage_path())));

                return [$free >= $this->rules->disk, "{$free}% free"];
            }),
            $this->ask('apart', function (): array {
                $bad = $this->separation->problems();

                return [$bad === [], $bad === [] ? 'All closed' : count($bad).' '.(count($bad) === 1 ? 'table is' : 'tables are').' open'];
            }),
            $this->ask('backup', function (): array {
                $last = Backup::query()->where('state', 'made')->latest()->first();

                return [NoticeReport::backupIsFresh(), $last === null ? 'There is none' : 'Last one '.$last->created_at->copy()->setTimezone(Country::zone())->format('j M, H:i')];
            }),
            $this->ask('restore', fn (): array => ($ok = NoticeReport::restoreIsProven()) ? [$ok, 'Tried this month'] : [$ok, 'Not in the last 31 days']),
            $this->ask('counts', function (): array {
                $late = [];

                $last = ['results' => DB::table('result_looks')->max('counted_at'), 'claims' => DB::table('claim_nights')->max('counted_at'), ...DB::table('night_counts')->pluck('counted_at', 'key')->all()];

                foreach ($last as $what => $at) {
                    // Never counted: this system is new.
                    $at !== null && Carbon::parse((string) $at)->lt(now()->subHours(app(ClaimStartRules::class)->number('nightHours'))) && $late[] = $what;
                }

                return [$late === [], $late === [] ? 'Counted' : 'Not counted last night: '.implode(' and ', $late)];
            }),
            $this->ask('claims', function (): array {
                $bad = array_column(array_filter(app(ClaimWatch::class)->looks(), fn (array $l): bool => $l['verdict'] === 'bad'), 'title');

                return [$bad === [], $bad === [] ? 'Inside the limits' : implode('. ', $bad)];
            }),
            $this->ask('room', function (): array {
                $used = self::used();
                $room = max(1, config()->integer('platform.cell_room'));

                $weeks = CellTalk::slow()['weeks'];
                // It takes weeks to get the next cell ready, so the speed counts too.
                $soon = $weeks !== null && $weeks <= app(HostingRules::class)->splitWeeks;

                return [100 * $used < $this->rules->nearlyFull * $room && ! $soon, number_format($used, 0, '.', ' ').' of '.number_format($room, 0, '.', ' ').' centres'.($soon ? ", full in about {$weeks} ".($weeks === 1 ? 'week' : 'weeks') : '')];
            }),
            $this->ask('cost', function (): array {
                // Percent only: who is on call may not see amounts.
                $bad = self::costs()['bad'];

                return [$bad === [], $bad === [] ? 'Inside what HQ allows' : implode('. ', $bad)];
            }),
            $this->ask('price', function (): array {
                $losing = self::costs()['losing'];

                return [$losing === [], $losing === [] ? 'No package costs more than it brings' : 'Costs more than it brings: '.implode(', ', $losing)];
            }),
            ...array_values(Cell::query()->whereNotNull('seen_at')->orderBy('name')->get()->map(fn (Cell $c): array => $this->cell($c))->all()),
        ];
    }

    /** Full minutes since the last sign of life. Null: never, or longer than an hour ago. */
    public static function silent(string $beat): ?int
    {
        $last = (int) Cache::get($beat, 0);

        return $last === 0 ? null : max(0, intdiv(now()->getTimestamp() - $last, 60));
    }

    /** Real centres in this cell. Practice rooms take no place. */
    public static function used(): int
    {
        return Centre::query()->where('cell', config()->string('platform.cell'))->whereNull('practice_of')->where('status', '<>', 'retired')->count();
    }

    /** @return array{bad: list<string>, losing: list<string>} */
    private static function costs(): array
    {
        /** @var array{bad: list<string>, losing: list<string>} */
        return Cache::remember('cell:costs', 600, fn (): array => app(CostDesk::class)->looks());
    }

    /** @return Look */
    private function cell(Cell $cell): array
    {
        $minutes = $cell->silentFor() ?? 0;

        return ['kind' => 'cell', 'about' => $cell->name, 'ok' => $minutes < $this->rules->silentMinutes, 'words' => $minutes < $this->rules->silentMinutes ? "{$cell->title} answers" : "{$cell->title} is silent"];
    }

    /**
     * @param  'errors'|'slow'|'messages'  $limit
     * @return array{bool, string}
     */
    private function share(string $limit, string $what, ?string $of, string $words): array
    {
        $rule = $this->rules->limits[$limit];
        $sum = $this->book->sum($rule['minutes']);
        $bad = $sum[$what];
        $all = $of === null ? $sum['sent'] + $sum['unsent'] : $sum[$of];

        return [$bad < $rule['least'] || 100 * $bad < $rule['share'] * $all, $all === 0 ? 'Nothing to count' : "{$bad} of {$all} {$words}"];
    }

    /**
     * @param  Closure(): array{bool, string}  $question
     * @return Look
     */
    private function ask(string $kind, Closure $question): array
    {
        try {
            [$ok, $words] = $question();
        } catch (Throwable $e) {
            report($e);
            // What cannot be looked at is not fine.
            [$ok, $words] = [false, 'Could not be looked at'];
        }

        return ['kind' => $kind, 'about' => '', 'ok' => $ok, 'words' => $words];
    }
}
