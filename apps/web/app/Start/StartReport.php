<?php

declare(strict_types=1);

namespace App\Start;

use App\Access\RoleBook;
use App\Centres\Centre;
use App\Country\Country;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** For HQ: which new centres stand still, and at which step. Never what is inside. */
final readonly class StartReport
{
    private const int WEEKS = 8;

    /** A day for the next call that has come, or no such day and nothing moved for some days. */
    private const string WAITS = '(s.ready_at is null and coalesce(s.next_on <= ?, coalesce(s.moved_at, centres.created_at) <= ?))';

    private const int WAITING = 200;

    private const int OTHERS = 100;

    public function __construct(private StartRules $rules, private RoleBook $roles) {}

    public function waiting(): int
    {
        return $this->centres()->whereRaw(self::WAITS, $this->waits())->count();
    }

    /** @return array<string, mixed> */
    public function board(): array
    {
        $country = Country::of(config()->string('platform.country'));
        $today = $country->today()->toDateString();
        $steps = array_column($this->rules->steps, 'title', 'key');
        $with = $this->waits();
        // Counted by the database, so the numbers are right with thousands of new centres too. The list begins with those who wait longest.
        $n = $this->centres()->selectRaw('count(*) filter (where centres.created_at >= ?) as fresh, count(*) filter (where '.self::WAITS.') as stuck, count(*) filter (where s.ready_at is not null) as ready, percentile_disc(0.5) within group (order by extract(epoch from s.seen_at - centres.created_at) / 3600) filter (where s.seen_at is not null) as hours', [now()->subDays(30), ...$with])->first();
        $pick = fn (Builder $q): array => $q->pluck('centres.id')->all();
        $ids = [...$pick($this->centres()->whereRaw(self::WAITS, $with)->orderByRaw('coalesce(s.moved_at, centres.created_at)')->limit(self::WAITING)), ...$pick($this->centres()->whereRaw('not '.self::WAITS, $with)->orderByDesc('centres.created_at')->limit(self::OTHERS))];
        $starts = CentreStart::query()->whereKey($ids)->get()->keyBy('for_centre_id');
        $rows = Centre::query()->whereKey($ids)->get()->map(function (Centre $c) use ($starts, $steps, $today, $country): array {
            $s = $starts->get($c->id);
            $gone = [...($s->done ?? []), ...($s->skipped ?? [])];
            $quiet = (int) ($s->moved_at ?? $c->created_at)->diffInDays(now());
            $ready = $s?->ready_at !== null;

            return [
                'id' => $c->id, 'name' => $c->name, 'package' => $this->roles->packageTitle($c->package), 'opened' => $c->created_at->copy()->setTimezone($country->timezone)->toDateString(), 'days' => (int) $c->created_at->diffInDays(now()),
                'done' => count(array_unique($gone)), 'of' => count($steps), 'step' => $ready ? null : $this->next($gone, $steps), 'quiet' => $quiet, 'ready' => $ready, 'came' => $c->first_opened_at !== null,
                // Somebody who has a day for the next call is not forgotten.
                'stuck' => ! $ready && $quiet >= $this->rules->stuckDays && ($s?->next_on === null || $s->next_on <= $today), 'patients' => $s->patients ?? 0, 'note' => $s->note ?? '', 'next' => $s?->next_on,
                'late' => ! $ready && $s?->next_on !== null && $s->next_on <= $today, 'hours' => $s?->seen_at === null ? null : max(1, (int) round($c->created_at->diffInHours($s->seen_at))),
            ];
        });

        return [
            'rows' => array_values($rows->sortBy(fn (array $r): string => ($r['late'] ? '0' : ($r['stuck'] ? '1' : ($r['ready'] ? '3' : '2'))).str_pad((string) (9999 - $r['quiet']), 5, '0', STR_PAD_LEFT))->all()),
            'numbers' => ['fresh' => (int) ($n->fresh ?? 0), 'stuck' => (int) ($n->stuck ?? 0), 'ready' => (int) ($n->ready ?? 0), 'hours' => isset($n->hours) ? max(1, (int) round((float) $n->hours)) : null],
            'where' => $this->where($steps), 'weeks' => $this->weeks($country), 'today' => $today,
        ];
    }

    public function note(Centre $centre, string $note, ?string $next, string $by): void
    {
        $row = CentreStart::query()->find($centre->id) ?? new CentreStart(['for_centre_id' => $centre->id, 'moved_at' => $centre->created_at]);
        $row->fill(['note' => $note === '' ? null : $note, 'next_on' => $next, 'noted_by' => $by])->save();
    }

    private function centres(): Builder
    {
        return DB::table('centres')->leftJoin('centre_starts as s', 's.for_centre_id', '=', 'centres.id')->where('centres.status', 'active')->where('centres.created_at', '>=', now()->subDays($this->rules->watchDays));
    }

    /** @return list<mixed> */
    private function waits(): array
    {
        return [Country::of(config()->string('platform.country'))->today()->toDateString(), now()->subDays($this->rules->stuckDays)];
    }

    /**
     * @param  list<string>  $gone
     * @param  array<string, string>  $steps
     */
    private function next(array $gone, array $steps): ?string
    {
        foreach ($steps as $key => $title) {
            if (! in_array($key, $gone, true)) {
                return $title;
            }
        }

        return null;
    }

    /**
     * @param  array<string, string>  $steps
     * @return list<array{name: string, value: int}>
     */
    private function where(array $steps): array
    {
        $counts = [];
        $list = fn (mixed $json): array => array_values(array_map(strval(...), (array) json_decode((string) $json, true)));

        foreach ($this->centres()->whereNull('s.ready_at')->selectRaw("coalesce(s.done, '[]')::text as done, coalesce(s.skipped, '[]')::text as skipped, count(*) as n")->groupByRaw('1, 2')->get() as $row) {
            $name = $this->next([...$list($row->done), ...$list($row->skipped)], $steps) ?? 'Almost ready';
            $counts[$name] = ($counts[$name] ?? 0) + (int) $row->n;
        }

        arsort($counts);

        return array_map(fn (string $name, int $n): array => ['name' => $name, 'value' => $n], array_keys($counts), array_values($counts));
    }

    /** @return array{labels: list<string>, opened: list<int>, ready: list<int>} */
    private function weeks(Country $country): array
    {
        $opened = $this->centres()->selectRaw("to_char(date_trunc('week', centres.created_at at time zone ?), 'YYYY-MM-DD') as week, count(*) as n", [$country->timezone])->groupByRaw('1')->pluck('n', 'week')->all();
        $ready = $this->centres()->whereNotNull('s.ready_at')->selectRaw("to_char(date_trunc('week', s.ready_at at time zone ?), 'YYYY-MM-DD') as week, count(*) as n", [$country->timezone])->groupByRaw('1')->pluck('n', 'week')->all();
        $weeks = array_map(fn (int $i): Carbon => Carbon::now($country->timezone)->startOfWeek()->subWeeks($i), range(self::WEEKS - 1, 0));
        $of = fn (array $counts): array => array_map(fn (Carbon $w): int => (int) ($counts[$w->toDateString()] ?? 0), $weeks);

        return ['labels' => array_map(fn (Carbon $w): string => $w->format('j M'), $weeks), 'opened' => $of($opened), 'ready' => $of($ready)];
    }
}
