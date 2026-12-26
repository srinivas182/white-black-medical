<?php

declare(strict_types=1);

namespace App\Protection;

use App\Access\HqAbility;
use App\Access\RoleBook;
use App\Backup\RestoreTest;
use App\Country\Country;
use App\Identity\Account;
use App\Identity\HqMember;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** One page: is the server set up safely, was it practised, is a breach open, who may do what. */
final readonly class ProtectionReport
{
    private const string ZONE = 'Africa/Johannesburg';

    public function __construct(private ProtectionRules $rules, private ServerCheck $server, private RoleBook $roles) {}

    /** The number in the menu: steps of a breach and practices that wait. */
    public function waiting(): int
    {
        return array_sum(array_column($this->breaches(), 'open')) + $this->due($this->drills());
    }

    public function hasOpenBreach(): bool
    {
        return array_sum(array_column($this->breaches(), 'open')) > 0;
    }

    /** @return array<string, mixed> */
    public function page(Request $request): array
    {
        $breaches = $this->breaches();
        $drills = $this->drills();
        $checks = $this->server->rows($request);
        $first = Country::of(config()->string('platform.country'))->today()->startOfMonth()->subMonthsNoOverflow(5);
        $gone = DB::table('account_erasures')->where('created_at', '>=', $first->copy()->shiftTimezone(self::ZONE))->selectRaw("to_char(created_at at time zone ?, 'YYYY-MM') as at, count(*) as n", [self::ZONE])->groupByRaw('1')->pluck('n', 'at');
        $months = array_map(fn (int $i): Carbon => $first->copy()->addMonthsNoOverflow($i), range(0, 5));
        $tests = RestoreTest::query()->with('backup')->latest()->orderByDesc('id')->limit(12)->get()->reverse()->values();
        $last = $tests->last();

        return [
            'checks' => $checks, 'breaches' => $breaches, 'drills' => $drills, 'team' => $this->team(),
            'numbers' => ['checksOpen' => count(array_filter($checks, fn (array $c): bool => ! $c['ok'])), 'stepsOpen' => array_sum(array_column($breaches, 'open')), 'drillsDue' => $this->due($drills),
                'leaving' => Account::query()->whereNotNull('leave_on')->count(), 'erased' => (int) $gone->sum()],
            'gone' => ['labels' => array_map(fn (Carbon $m): string => $m->format('M'), $months), 'values' => array_map(fn (Carbon $m): int => (int) ($gone[$m->format('Y-m')] ?? 0), $months)],
            'restores' => ['labels' => array_values($tests->map(fn (RestoreTest $t): string => $t->created_at->copy()->setTimezone(self::ZONE)->format('j M'))->all()), 'seconds' => array_values($tests->map(fn (RestoreTest $t): int => $t->seconds)->all()), 'rows' => $last === null ? null : (int) array_sum($last->backup->tables)],
        ];
    }

    /** @return list<array{id: string, number: int, title: string, words: string, whose: string, found: string, by: string, open: int, late: int, steps: list<array{key: string, title: string, note: string, link: ?string, due: string, late: bool, done: ?array{by: string, at: string, words: string, skipped: bool}}>}> */
    private function breaches(): array
    {
        return array_values(Breach::query()->with('done')->orderByDesc('found_at')->orderByDesc('number')->limit(50)->get()->map(function (Breach $b): array {
            $done = $b->done->keyBy('step');
            $steps = array_map(function (array $s) use ($b, $done): array {
                $due = $b->found_at->copy()->addHours($s['hours']);
                $line = $done->get($s['key']);

                return ['key' => $s['key'], 'title' => $s['title'], 'note' => $s['note'], 'link' => $s['link'] ?? null, 'due' => $this->time($due), 'late' => $line === null && $due->isPast(),
                    'done' => $line === null ? null : ['by' => $line->by, 'at' => $this->time($line->created_at), 'words' => $line->words, 'skipped' => $line->skipped]];
            }, $this->rules->steps($b->whose));

            return ['id' => $b->id, 'number' => $b->number, 'title' => $b->title, 'words' => $b->words, 'whose' => $b->whose, 'found' => $this->time($b->found_at), 'by' => $b->by,
                'open' => count(array_filter($steps, fn (array $s): bool => $s['done'] === null)), 'late' => count(array_filter($steps, fn (array $s): bool => $s['late'])), 'steps' => $steps];
        })->all());
    }

    /** @return list<array{key: string, title: string, note: string, auto: bool, days: int, state: string, last: ?array{at: string, by: string, ok: bool, minutes: int, words: string}, next: ?string}> */
    private function drills(): array
    {
        $today = Country::of(config()->string('platform.country'))->today();
        $hand = Drill::query()->orderByRaw('kind, day desc, created_at desc, id desc')->selectRaw('distinct on (kind) *')->get()->keyBy('kind');
        $test = RestoreTest::query()->latest()->orderByDesc('id')->first();

        return array_map(function (array $d) use ($today, $hand, $test): array {
            $line = $hand->get($d['key']);
            $last = match (true) {
                $d['auto'] => $test === null ? null : ['day' => $test->created_at->copy()->setTimezone(self::ZONE)->toDateString(), 'by' => 'The closed server', 'ok' => $test->ok, 'minutes' => (int) ceil($test->seconds / 60), 'words' => $test->ok ? count($test->checks).' checks, all good' : (string) (collect($test->checks)->firstWhere('ok', false)['title'] ?? '')],
                default => $line === null ? null : ['day' => $line->day, 'by' => $line->by, 'ok' => $line->ok, 'minutes' => $line->minutes, 'words' => $line->words],
            };
            $about = ['key' => $d['key'], 'title' => $d['title'], 'note' => $d['note'], 'auto' => $d['auto'], 'days' => $d['days']];

            if ($last === null) {
                return [...$about, 'state' => 'never', 'last' => null, 'next' => null];
            }

            $next = Carbon::parse($last['day'])->addDays($d['days']);
            $state = $last['ok'] ? ($next->toDateString() < $today->toDateString() ? 'due' : 'ok') : 'failed';

            return [...$about, 'state' => $state, 'last' => [...$last, 'at' => Carbon::parse($last['day'])->format('j M Y')], 'next' => $next->format('j M Y')];
        }, $this->rules->drills());
    }

    /** @param  list<array{state: string}>  $drills */
    private function due(array $drills): int
    {
        return count(array_filter($drills, fn (array $d): bool => $d['state'] !== 'ok'));
    }

    /** @return list<array{id: string, name: string, role: string, may: list<string>, last: ?string}> */
    private function team(): array
    {
        $last = DB::table('hq_activities')->groupBy('hq_member_id')->selectRaw('hq_member_id, max(created_at) as at')->pluck('at', 'hq_member_id');

        return array_values(HqMember::query()->orderBy('name')->get()->map(fn (HqMember $m): array => [
            'id' => $m->id, 'name' => $m->name, 'role' => $this->roles->title($m->role),
            'may' => array_values(array_map(fn (HqAbility $a): string => $a->words(), array_filter(HqAbility::cases(), $m->may(...)))),
            'last' => isset($last[$m->id]) ? $this->time(new Carbon((string) $last[$m->id])) : null,
        ])->all());
    }

    private function time(Carbon $at): string
    {
        return $at->copy()->setTimezone(self::ZONE)->format('j M Y, H:i');
    }
}
