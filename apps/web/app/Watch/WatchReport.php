<?php

declare(strict_types=1);

namespace App\Watch;

use App\Access\HqAbility;
use App\Access\RoleBook;
use App\Country\Country;
use App\Failures\NightReport;
use App\Identity\HqMember;
use App\Safety\NoticeReport;
use Illuminate\Database\Eloquent\Collection as Rows;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** The page of the person on call. */
final readonly class WatchReport
{
    public function __construct(private WatchRules $rules, private RoleBook $roles, private CellTalk $talk, private NightReport $nights) {}

    public function waiting(): int
    {
        return Alarm::query()->whereNull('ended_at')->count() + Alarm::toExplain()->count();
    }

    /** @return array<string, mixed> */
    public function page(HqMember $me): array
    {
        $open = Alarm::query()->with('taker')->whereNull('ended_at')->orderByRaw("level = 'now' desc, taken_by is not null")->orderByDesc('created_at')->limit(50)->get();
        $ask = Alarm::toExplain()->with('taker')->latest()->limit(20)->get();
        $past = Alarm::query()->with('taker')->whereNotNull('ended_at')->whereKeyNot($ask->modelKeys())->latest()->limit(20)->get();
        $lines = $this->lines($open->concat($ask)->concat($past), $me);
        /** @param Rows<int, Alarm> $of */
        $pick = fn (Rows $of): array => array_map(fn (string $id): array => $lines[$id], array_values($of->pluck('id')->all()));
        $weeks = $this->weeks();

        return [
            'open' => $pick($open), 'toExplain' => $pick($ask), 'past' => $pick($past), 'checks' => $this->checks(), 'now' => $weeks[0], 'weeks' => $weeks, 'people' => $this->people(), 'mayPlan' => $me->may(HqAbility::HandleUpdates),
            'good' => $this->good(), 'hours' => $this->hours(), 'cells' => $this->cells(), 'nights' => $this->nights->page(),
            'answered' => ($m = DB::table('alarms')->whereNotNull('taken_at')->where('level', 'now')->where('created_at', '>', now()->subDays(90))->selectRaw('percentile_cont(0.5) within group (order by extract(epoch from taken_at - created_at)) as m')->value('m')) === null ? null : (int) ceil($m / 60),
            'perWeek' => DB::table('alarms')->where('level', 'now')->whereNotIn('kind', ['test', 'practice'])->where('created_at', '>', now()->subDays(7))->count(),
            'kinds' => array_values(DB::table('alarms')->whereNotIn('kind', ['test', 'practice'])->where('created_at', '>', now()->subDays(90))->selectRaw('kind, count(*) as n')->groupBy('kind')->orderByDesc('n')->limit(8)->get()
                ->map(fn (object $k): array => ['name' => $this->rules->kinds[$k->kind]['title'] ?? $k->kind, 'value' => (int) $k->n])->all()),
        ];
    }

    /** @return list<array<string, mixed>> This cell first */
    public function cells(): array
    {
        $own = $this->talk->own();
        $line = fn (array $r): array => ['test' => $r['test'], 'version' => $r['version'], 'used' => $r['used'], 'room' => $r['room'], 'alarms' => $r['alarms'], 'samePhones' => $r['print'] === $own['print'],
            'country' => $r['country'] ?? null, 'place' => $r['place'] ?? null, 'weeks' => $r['weeks'] ?? null, 'setup' => $r['setup'] ?? null, 'only' => $r['only'] ?? null, 'kit' => $r['kit'] ?? null, 'places' => $r['places'] ?? null, 'open' => $r['open'] ?? null, 'backup' => isset($r['backup']) ? $this->time(Carbon::createFromTimestamp($r['backup'])) : null,
            // Null: a cell with an older program does not say it.
            'backupFresh' => array_key_exists('backup', $r) ? $r['backup'] !== null && $r['backup'] > now()->subHours(NoticeReport::BACKUP_HOURS)->getTimestamp() : null];

        return [
            ['name' => $me = config()->string('platform.cell'), 'title' => $me, 'own' => true, 'address' => null, 'state' => $own['ok'] ? 'works' : 'trouble', 'seen' => null, ...$line($own)],
            ...array_values(Cell::query()->orderBy('name')->get()->map(fn (Cell $c): array => [
                'name' => $c->name, 'title' => $c->title, 'own' => false, 'address' => $c->address, 'seen' => $c->seen_at === null ? null : $this->time($c->seen_at),
                'state' => match (true) {
                    $c->report === null => 'waiting', ($c->silentFor() ?? 0) >= $this->rules->silentMinutes => 'silent', $c->report['ok'] => 'works', default => 'trouble'
                },
                ...($c->report === null ? ['test' => false, 'version' => null, 'used' => null, 'room' => null, 'alarms' => 0, 'samePhones' => true, 'country' => null, 'place' => null, 'weeks' => null, 'setup' => null, 'only' => null, 'kit' => null, 'places' => null, 'open' => null, 'backup' => null, 'backupFresh' => null] : $line($c->report)),
            ])->all()),
        ];
    }

    /** @return list<array{key: string, title: string, ok: bool, words: string}> */
    private function checks(): array
    {
        $silent = Eyes::silent('beat:timer');
        $alive = $silent !== null && $silent < $this->rules->silentMinutes;
        $rows = DB::table('watch_checks')->get();
        $order = array_flip(array_keys($this->rules->kinds));

        return [
            ['key' => 'timer', 'title' => 'The timer', 'ok' => $alive, 'words' => $alive ? 'Alive. It looks at everything each minute' : 'It stands still. What you see below is old'],
            ...array_values($rows->sortBy(fn (object $c): string => sprintf('%d%03d%s', $c->ok ? 1 : 0, $order[$c->kind] ?? 999, $c->about))
                ->map(fn (object $c): array => ['key' => "{$c->kind}/{$c->about}", 'title' => ($this->rules->kinds[$c->kind]['looks'] ?? $c->kind).($c->about === '' ? '' : ": {$c->about}"), 'ok' => (bool) $c->ok, 'words' => $c->words])->all()),
        ];
    }

    /** @return non-empty-list<array{start: string, first: ?string, second: ?string, firstId: ?string, secondId: ?string, now: bool}> */
    private function weeks(): array
    {
        $first = DutyWeek::current();
        $planned = DutyWeek::query()->where('start', '>=', $first->toDateString())->get()->keyBy(fn (DutyWeek $w): string => substr($w->start, 0, 10));
        $names = HqMember::query()->whereKey($planned->pluck('first_id')->merge($planned->pluck('second_id'))->filter()->unique()->all())->get()->filter(fn (HqMember $m): bool => $m->may(HqAbility::KeepRunning))->pluck('name', 'id');

        return array_map(function (int $n) use ($first, $planned, $names): array {
            $day = $first->copy()->addWeeks($n)->toDateString();
            $week = $planned->get($day);
            [$a, $b] = [$week !== null && $names->has($week->first_id) ? $week->first_id : null, $week?->second_id !== null && $names->has($week->second_id) ? $week->second_id : null];

            return ['start' => $day, 'first' => $a === null ? null : $names[$a], 'second' => $b === null ? null : $names[$b], 'firstId' => $a, 'secondId' => $b, 'now' => $n === 0];
        }, range(0, 7));
    }

    /** @return list<array{id: string, name: string, role: string, nights: int}> */
    private function people(): array
    {
        $nights = DB::table('alarm_calls')->where('created_at', '>', now()->subDays(28))->whereRaw('(extract(hour from created_at at time zone ?) >= 20 or extract(hour from created_at at time zone ?) < 7)', [Country::zone(), Country::zone()])
            ->selectRaw("hq_member_id, count(distinct (created_at at time zone ? - interval '12 hours')::date) as n", [Country::zone()])->groupBy('hq_member_id')->pluck('n', 'hq_member_id');

        return array_values(HqMember::query()->orderBy('name')->orderBy('id')->get()->filter(fn (HqMember $m): bool => $m->may(HqAbility::KeepRunning))
            ->map(fn (HqMember $m): array => ['id' => $m->id, 'name' => $m->name, 'role' => $this->roles->title($m->role), 'nights' => (int) ($nights[$m->id] ?? 0)])->all());
    }

    /** @return array{share: ?float, minutes: int, bad: int, missing: int} */
    private function good(): array
    {
        $now = now()->startOfMinute();
        $sum = DB::table('watch_minutes')->where('minute', '>=', $now->copy()->subDays(30))->where('minute', '<', $now)
            ->selectRaw('min(minute) as since, count(*)::int as n, (count(*) filter (where errors > 0 and 100 * errors >= ? * pages))::int as bad', [$this->rules->limits['errors']['share']])->first();

        if ($sum === null || $sum->since === null) {
            return ['share' => null, 'minutes' => 0, 'bad' => 0, 'missing' => 0];
        }

        $minutes = (int) Carbon::parse((string) $sum->since)->diffInMinutes($now);
        $missing = max(0, $minutes - $sum->n);

        return ['share' => $minutes === 0 ? null : 100 * max(0, $minutes - $missing - $sum->bad) / $minutes, 'minutes' => $minutes, 'bad' => $sum->bad, 'missing' => $missing];
    }

    /** @return array{labels: list<string>, errors: list<float>, slow: list<float>, pages: list<int>} */
    private function hours(): array
    {
        $from = now()->startOfHour()->subHours(23);
        $rows = DB::table('watch_minutes')->where('minute', '>=', $from)->selectRaw("extract(epoch from date_trunc('hour', minute))::bigint as h, sum(pages)::int as pages, sum(errors)::int as errors, sum(slow)::int as slow")->groupBy('h')->get()->keyBy('h');
        $hours = array_map(fn (int $n): Carbon => $from->copy()->addHours($n), range(0, 23));
        $of = fn (Carbon $h, string $what): int => (int) ($rows->get($h->getTimestamp())->{$what} ?? 0);
        $share = fn (string $what): array => array_map(fn (Carbon $h): float => $of($h, 'pages') === 0 ? 0.0 : round(100 * $of($h, $what) / $of($h, 'pages'), 1), $hours);

        return ['labels' => array_map(fn (Carbon $h): string => $h->copy()->setTimezone(Country::zone())->format('H:00'), $hours), 'errors' => $share('errors'), 'slow' => $share('slow'), 'pages' => array_map(fn (Carbon $h): int => $of($h, 'pages'), $hours)];
    }

    /**
     * @param  Rows<int, Alarm>  $alarms
     * @return array<string, array<string, mixed>>
     */
    private function lines(Rows $alarms, HqMember $me): array
    {
        $ids = $alarms->modelKeys();
        /** @var array<string, list<array{name: string, at: string, arrived: bool}>> $calls */
        $calls = [];
        /** @var array<string, list<array{by: string, words: string, at: string}>> $notes */
        $notes = [];

        foreach (DB::table('alarm_calls')->join('hq_members as m', 'm.id', '=', 'alarm_calls.hq_member_id')->whereIn('alarm_id', $ids)->orderBy('alarm_calls.id')->limit(2000)->get(['alarm_id', 'm.name', 'went_out', 'alarm_calls.created_at']) as $c) {
            $calls[(string) $c->alarm_id][] = ['name' => (string) $c->name, 'at' => $this->time(Carbon::parse((string) $c->created_at)), 'arrived' => (bool) $c->went_out];
        }

        foreach (DB::table('alarm_notes')->whereIn('alarm_id', $ids)->orderBy('id')->limit(2000)->get() as $n) {
            $notes[(string) $n->alarm_id][] = ['by' => (string) $n->by, 'words' => (string) $n->words, 'at' => $this->time(Carbon::parse((string) $n->created_at))];
        }

        $lines = [];
        $hospitals = $this->nights->ofAlarms($ids);

        foreach ($alarms as $a) {
            $kind = $this->rules->kinds[$a->kind] ?? ['title' => $a->kind, 'todo' => []];
            $lines[$a->id] = [
                'id' => $a->id, 'kind' => $a->kind, 'title' => $kind['title'], 'words' => $a->words, 'level' => $a->level, 'todo' => $kind['todo'], 'began' => $this->time($a->created_at),
                'minutes' => (int) $a->created_at->diffInMinutes($a->ended_at ?? now()), 'takenBy' => $a->taker?->name, 'mine' => $a->taken_by === $me->id,
                'takenAfter' => $a->taken_at === null ? null : (int) $a->created_at->diffInMinutes($a->taken_at), 'ended' => $a->ended_at === null ? null : $this->time($a->ended_at), 'lesson' => $a->lesson,
                'calls' => array_slice($calls[$a->id] ?? [], 0, 30), 'notes' => array_slice($notes[$a->id] ?? [], 0, 50), 'hospital' => $hospitals[$a->id] ?? null,
            ];
        }

        return $lines;
    }

    private function time(Carbon $at): string
    {
        return $at->copy()->setTimezone(Country::zone())->format('D j M, H:i');
    }
}
