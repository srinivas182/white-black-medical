<?php

declare(strict_types=1);

namespace App\ResultWatch;

use App\Access\Ability;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Lab\LabPlace;
use App\Lab\LabRules;
use App\Lab\LabTest;
use App\Plain\PlainRules;
use App\Plain\PlainTest;
use App\Tenancy\CentreContext;
use App\TestWords\TestWordDesk;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Once a night, centre by centre. Only sums leave a centre, and what it still needs. */
final readonly class ResultMeasure
{
    /** Hours: a question waited less than this. The last group is everything longer, and what still waits. */
    public const array WAITS = [4, 24, 72];

    public function __construct(private ResultWatchRules $rules, private LabRules $lab, private PlainRules $plain, private TestWordDesk $texts, private CentreContext $context) {}

    public function run(): void
    {
        $marks = array_map(fn (array $t): string => $t['mark'], $this->texts->all());
        [$weeks, $looks, $needs] = [[], [], []];
        $from = Carbon::now(Country::zone())->startOfWeek()->subWeeks($this->rules->number('weeks') - 1);

        foreach (Centre::query()->where(['status' => 'active', 'cell' => config()->string('platform.cell')])->whereNull('practice_of')->lazyById(200) as $centre) {
            try {
                [$w, $l, $n] = $this->context->run($centre->id, fn (): array => [$this->weeks($from, $marks), $this->looks(), $this->needs()]);
            } catch (Throwable $e) {
                // One centre with a problem must not stop the others.
                report($e);

                continue;
            }

            $needs[$centre->id] = $n;

            foreach ($w as $key => $row) {
                $was = $weeks[$key] ?? ['centres' => 0, 'shown' => 0, 'opened' => 0, 'asked' => 0, 'waits' => array_fill(0, count(self::WAITS) + 1, 0)];
                $weeks[$key] = ['centres' => $was['centres'] + 1, 'shown' => $was['shown'] + $row['shown'], 'opened' => $was['opened'] + $row['opened'], 'asked' => $was['asked'] + $row['asked'], 'waits' => array_map(fn (int $a, int $b): int => $a + $b, $was['waits'], $row['waits'])];
            }

            foreach ($l as $key => [$of, $bad]) {
                $looks[$key] = ['centres' => ($looks[$key]['centres'] ?? 0) + ($of > 0 ? 1 : 0), 'of' => ($looks[$key]['of'] ?? 0) + $of, 'bad' => ($looks[$key]['bad'] ?? 0) + $bad];
            }
        }

        // Taps have no centre, on purpose.
        isset($looks['stuck']) && $looks['stuck']['bad'] = DB::table('test_text_stucks')->where('created_at', '>=', now()->subDays($this->rules->number('days')))->count();
        $this->keep($from, $weeks, $looks, $needs);
    }

    /**
     * @param  array<string, array{centres: int, shown: int, opened: int, asked: int, waits: list<int>}>  $weeks
     * @param  array<string, array{centres: int, of: int, bad: int}>  $looks
     * @param  array<string, list<string>>  $needs
     */
    private function keep(Carbon $from, array $weeks, array $looks, array $needs): void
    {
        DB::transaction(function () use ($from, $weeks, $looks, $needs): void {
            $now = now();
            DB::table('result_weeks')->where('week', '>=', $from->toDateString())->orWhere('week', '<', $from->copy()->subWeeks($this->rules->number('keepWeeks'))->toDateString())->delete();
            $rows = [];

            foreach ($weeks as $key => $w) {
                [$week, $text, $mark] = explode('|', $key);
                $rows[] = ['week' => $week, 'text_key' => $text, 'mark' => $mark, ...$w, 'waits' => json_encode($w['waits']), 'counted_at' => $now];
            }

            foreach (array_chunk($rows, 500) as $some) {
                DB::table('result_weeks')->insert($some);
            }

            DB::table('result_looks')->upsert([['day' => Country::here()->today()->toDateString(), 'numbers' => json_encode((object) $looks), 'counted_at' => $now]], ['day'], ['numbers', 'counted_at']);
            DB::table('result_looks')->where('day', '<', Country::here()->today()->subDays(400)->toDateString())->delete();
            DB::table('result_needs')->delete();

            foreach (array_chunk($needs, 500, true) as $some) {
                DB::table('result_needs')->insert(array_map(fn (string $id, array $n): array => ['for_centre_id' => $id, 'needs' => json_encode($n), 'counted_at' => $now], array_keys($some), $some));
            }
        });
    }

    /**
     * By the week when a result was shown. "all" counts each result once, the others once for each of our texts that stands under it.
     *
     * @param  array<string, string>  $marks  The words of now, for a test system where nobody has signed
     * @return array<string, array{shown: int, opened: int, asked: int, waits: list<int>}>
     */
    private function weeks(Carbon $from, array $marks): array
    {
        [$a, $b, $c] = self::WAITS;
        $found = $this->select(<<<'SQL'
            with letters as (
                select l.id, l.opened_at, to_char(date_trunc('week', l.created_at at time zone ?), 'YYYY-MM-DD') as week, w.test_id
                from result_letters l join lab_works w on w.id = l.work_id where l.created_at >= ?
            ), texts as (
                select p.test_id, p.text_key as key from plain_tests p where p.text_key is not null
                union select p.test_id, v.value from plain_tests p cross join lateral jsonb_each_text(case when jsonb_typeof(p.part_keys) = 'object' then p.part_keys else '{}'::jsonb end) v
            ), lines as (
                select id, week, opened_at, 'all' as key from letters
                union all select l.id, l.week, l.opened_at, coalesce(t.key, 'other') from letters l left join texts t on t.test_id = l.test_id
            )
            select l.week, l.key, case when l.key in ('all', 'other') then '' else coalesce(m.mark, '') end as mark, count(*) as shown, count(l.opened_at) as opened, count(*) filter (where exists (select 1 from result_talks t where t.letter_id = l.id and t.side = 'patient')) as asked
            from lines l left join lateral (select r.mark from test_text_reads r where r.text_key = l.key and r.answer = 'yes' and r.created_at <= coalesce(l.opened_at, now()) order by r.created_at desc, r.id desc limit 1) m on true
            group by 1, 2, 3
            SQL, [Country::zone(), $from->copy()->utc()]);
        $waits = [];

        foreach ($this->select(<<<'SQL'
            select to_char(date_trunc('week', l.created_at at time zone ?), 'YYYY-MM-DD') as week, count(*) filter (where q.hours < ?) as a, count(*) filter (where q.hours >= ? and q.hours < ?) as b, count(*) filter (where q.hours >= ? and q.hours < ?) as c, count(*) filter (where q.hours >= ?) as d
            from result_letters l join (
                select letter_id, waited / 60.0 as hours from result_talks where waited is not null
                union all select id, extract(epoch from now() - asked_at) / 3600 from result_letters where asked_at < now() - make_interval(hours => ?)
            ) q on q.letter_id = l.id where l.created_at >= ? group by 1
            SQL, [Country::zone(), $a, $a, $b, $b, $c, $c, $this->plain->answerHours, $from->copy()->utc()]) as $w) {
            $waits[$w->week] = [(int) $w->a, (int) $w->b, (int) $w->c, (int) $w->d];
        }

        $out = [];

        foreach ($found as $r) {
            $mark = in_array($r->key, ['all', 'other'], true) ? '' : ($r->mark === '' ? ($marks[$r->key] ?? '') : $r->mark);
            // Opened before the first signature counts for the same words.
            $was = $out["{$r->week}|{$r->key}|{$mark}"] ?? ['shown' => 0, 'opened' => 0, 'asked' => 0];
            $out["{$r->week}|{$r->key}|{$mark}"] = ['shown' => $was['shown'] + (int) $r->shown, 'opened' => $was['opened'] + (int) $r->opened, 'asked' => $was['asked'] + (int) $r->asked, 'waits' => $r->key === 'all' ? ($waits[$r->week] ?? [0, 0, 0, 0]) : [0, 0, 0, 0]];
        }

        return $out;
    }

    /**
     * With the clock of the program, so that the database and we speak of the same moment.
     *
     * @param  array<int, mixed>  $with
     * @return list<\stdClass>
     */
    private function select(string $sql, array $with): array
    {
        /** @var list<\stdClass> */
        return DB::select(str_replace('now()', "'".now()->utc()->format('Y-m-d H:i:s.u')."+00'::timestamptz", $sql), $with);
    }

    /** @return array<string, array{int, int}> For each number: cases, and those that were not good. Only what is old enough to know */
    private function looks(): array
    {
        $since = now()->subDays($this->rules->number('days'));
        $one = function (string $sql, array $with): array {
            $r = $this->select($sql, $with)[0];

            return [(int) $r->n, (int) $r->bad];
        };
        [$read, $open] = [$this->lab->readDays, $this->plain->openDays];

        return [
            'call' => $one("select count(*) as n, count(*) filter (where called_at is null or called_at > released_at + make_interval(mins => ?)) as bad from lab_works where flag = 'call' and released_at >= ? and released_at <= now() - make_interval(mins => ?)", [$this->lab->callMinutes, $since, $this->lab->callMinutes]),
            'read' => $one('select count(*) as n, count(*) filter (where seen_at is null or seen_at > released_at + make_interval(days => ?)) as bad from lab_works where released_at >= ? and released_at <= now() - make_interval(days => ?)', [$read, $since->copy()->subDays($read), $read]),
            'open' => $one('select count(*) as n, count(*) filter (where opened_at is null and called_at is null) as bad from result_letters where gone_at is null and created_at >= ? and created_at <= now() - make_interval(days => ?)', [$since->copy()->subDays($open), $open]),
            'wait' => $one('select (select count(*) from result_talks where waited is not null and created_at >= ?) + (select count(*) from result_letters where asked_at < now() - make_interval(hours => ?)) as n, (select count(*) from result_talks where waited > ? and created_at >= ?) + (select count(*) from result_letters where asked_at < now() - make_interval(hours => ?)) as bad', [$since, $this->plain->answerHours, $this->plain->answerHours * 60, $since, $this->plain->answerHours]),
            'stuck' => [(int) DB::scalar('select count(*) from result_letters l join lab_works w on w.id = l.work_id join plain_tests p on p.test_id = w.test_id where l.opened_at >= ? and (p.text_key is not null or p.part_keys is not null)', [$since]), 0],
        ];
    }

    /** @return list<string> Keys of result-watch.json */
    private function needs(): array
    {
        $labs = LabPlace::query()->where('active', true)->get();
        $own = $labs->where('own', true);
        $tests = LabTest::query()->where('active', true)->whereIn('lab_id', $own->modelKeys())->whereNotNull('parts')->get(['id', 'centre_id', 'signer']);
        $team = StaffMember::query()->where('status', 'active')->get();
        $may = fn (Ability $a): int => $team->filter(fn (StaffMember $m): bool => $m->may($a))->count();

        return array_values(array_filter([
            $labs->isEmpty() ? 'no_lab' : null,
            $own->isEmpty() ? 'no_own' : null,
            $own->isNotEmpty() && $tests->isEmpty() ? 'no_parts' : null,
            $may(Ability::ReleaseResults) < 2 ? 'one_only' : null,
            $tests->contains('signer', 'pathologist') && $may(Ability::SignResults) === 0 ? 'no_path' : null,
            $may(Ability::ShowResults) === 0 ? 'no_doctor' : null,
            PlainTest::query()->where(fn ($q) => $q->whereNotNull('text_key')->orWhereNotNull('part_keys'))->doesntExist() ? 'no_words' : null,
        ]));
    }
}
