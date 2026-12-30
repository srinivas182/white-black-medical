<?php

declare(strict_types=1);

namespace App\HospitalCare;

use App\Access\HqAbility;
use App\Centres\Centre;
use App\Country\Country;
use App\Failures\NightCall;
use App\Identity\HqMember;
use App\Support\HelpReport;
use App\Support\HelpRequest;
use App\Updates\UpdateRules;
use App\Updates\Updates;
use App\Watch\Alarm;
use App\Watch\DutyWeek;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

/** What HQ sees of hospitals in their first weeks. Numbers, and words that HQ wrote. */
final readonly class HospitalCarePages
{
    public function __construct(private CareRules $rules, private HelpReport $help, private Updates $updates, private UpdateRules $news) {}

    /** @return array<string, mixed> */
    public function board(HqMember $me): array
    {
        $country = Country::here();
        $today = $country->today()->toDateString();
        $rows = $this->rows($today);
        $calls = NightCall::query()->whereNull('practice_id')->where('created_at', '>', now()->subDays($this->rules->number('days')))->count();

        return [
            'today' => $today, 'rows' => $rows, 'calls' => $calls, 'people' => $this->people(), 'plan' => $this->plan($country), 'mayPlan' => $me->may(HqAbility::HandleUpdates),
            // Hospitals that can be put on the list by hand.
            'others' => array_values(Centre::query()->where('status', 'active')->where(fn ($q) => $q->where('package', 'hospital')->orWhereIn('id', DB::table('country_pilots')->whereNull('off_at')->select('for_centre_id')))->whereNull('practice_of')->whereNotIn('id', array_column($rows, 'id'))->orderBy('name')->limit(300)->get(['id', 'name'])->map(fn (Centre $c): array => ['id' => $c->id, 'name' => $c->name])->all()),
        ];
    }

    /** @return array<string, mixed> */
    public function one(string $id, HqMember $me): array
    {
        $centre = Centre::query()->whereNull('practice_of')->findOrFail($id);
        $country = Country::of($centre->country);
        $today = $country->today();
        $row = $this->rows($today->toDateString(), $centre->id)[0] ?? abort(404);
        $from = $today->copy()->startOfWeek()->subWeeks($this->rules->number('weeks') - 1);
        $weeks = array_map(fn (int $n): string => $from->copy()->addWeeks($n)->toDateString(), range(0, $this->rules->number('weeks') - 1));
        $week = fn (Carbon $at): string => $at->copy()->setTimezone($country->timezone)->startOfWeek()->toDateString();
        $asked = HelpRequest::query()->where('for_centre_id', $centre->id)->where('created_at', '>=', $from)->get(['id', 'created_at'])->toBase()->countBy(fn (HelpRequest $r): string => $week($r->created_at));
        $calls = NightCall::query()->with('alarm')->where('for_centre_id', $centre->id)->whereNull('practice_id')->where('created_at', '>=', $from)->orderByDesc('created_at')->get()->toBase();
        $called = $calls->countBy(fn (NightCall $c): string => $week($c->created_at));
        $talks = DB::table('hospital_talks')->where('for_centre_id', $centre->id)->orderByDesc('created_at')->limit($this->rules->number('talks'))->get();
        $promises = DB::table('hospital_promises')->where('for_centre_id', $centre->id)->orderByRaw('done_at is not null')->orderBy('due_on')->orderBy('id')->limit(100)->get();

        return [
            'today' => $today->toDateString(), 'row' => $row, 'people' => $this->people(), 'careId' => $row['careId'],
            'open' => array_values(HelpRequest::query()->where(['for_centre_id' => $centre->id, 'stage' => 'open'])->orderByDesc('urgent')->orderBy('waiting_since')->limit(30)->get()->map($this->help->line(...))->all()),
            'calls' => array_values($calls->take(10)->map(fn (NightCall $c): array => ['id' => $c->id, 'at' => $this->time($c->created_at, $country), 'taken' => $c->alarm->taken_at === null ? null : (int) $c->created_at->diffInMinutes($c->alarm->taken_at), 'over' => $c->alarm->ended_at !== null])->all()),
            'weeks' => array_map(fn (string $w): string => Carbon::parse($w)->format('j M'), $weeks), 'asked' => array_map(fn (string $w): int => $asked[$w] ?? 0, $weeks), 'called' => array_map(fn (string $w): int => $called[$w] ?? 0, $weeks),
            'talks' => array_values($talks->map(fn (stdClass $t): array => ['id' => $t->id, 'words' => $t->words, 'next' => $t->next_on, 'by' => $t->by, 'at' => $this->time(Carbon::parse($t->created_at), $country)])->all()),
            'promises' => array_values($promises->map(fn (stdClass $p): array => ['id' => $p->id, 'talk' => $p->talk_id, 'words' => $p->words, 'who' => $p->who, 'due' => $p->due_on, 'done' => $p->done_at === null ? null : ['by' => $p->done_by, 'at' => $this->time(Carbon::parse($p->done_at), $country), 'words' => $p->done_words]])->all()),
            'starts' => array_values(DB::table('start_sums')->where('for_centre_id', $centre->id)->orderByDesc('department')->get()->map(fn (stdClass $s): array => ['key' => $s->department, 'state' => $s->state, 'goes' => $s->goes_on, 'open' => $s->open, 'serious' => $s->serious])->all()),
            // Functions that are still being given out: with these a hospital is among the first.
            'young' => array_values(array_map(fn (string $k): string => (string) $this->news->all[$k]['title'], array_filter($this->updates->of($centre), fn (string $k): bool => DB::table('updates')->where(['key' => $k])->whereNot('state', 'done')->exists()))),
        ];
    }

    /**
     * Every hospital with a ward that works with us, and every one that HQ put on the list.
     *
     * @return list<array<string, mixed>>
     */
    private function rows(string $today, ?string $only = null): array
    {
        $cares = DB::table('hospital_cares')->whereIn('id', DB::table('hospital_cares')->groupBy('for_centre_id')->selectRaw('max(id)'))->get()->keyBy('for_centre_id');
        $sums = DB::table('ward_plan_sums')->get()->keyBy('for_centre_id');
        $ids = $only !== null ? [$only] : array_values(array_unique([...$cares->whereNotNull('hq_member_id')->keys()->all(), ...$sums->where('live', '>', 0)->keys()->reject(fn (string $id): bool => $cares->has($id) && $cares[$id]->hq_member_id === null)->all()]));
        $names = HqMember::query()->whereKey($cares->pluck('hq_member_id')->filter()->all())->pluck('name', 'id');
        $help = DB::table('help_requests')->whereIn('for_centre_id', $ids)->where('stage', 'open')->groupBy('for_centre_id')->selectRaw('for_centre_id, count(*)::int as n, count(*) filter (where urgent)::int as urgent, min(waiting_since) as since')->get()->keyBy('for_centre_id');
        $alarms = Alarm::query()->where('kind', 'hospital')->whereNull('ended_at')->whereIn('about', $ids)->pluck('about')->flip();
        $calls = DB::table('night_calls')->whereIn('for_centre_id', $ids)->whereNull('practice_id')->where('created_at', '>', now()->subDays($this->rules->number('days')))->groupBy('for_centre_id')->selectRaw('for_centre_id, count(*)::int as n')->pluck('n', 'for_centre_id');
        $serious = DB::table('start_sums')->whereIn('for_centre_id', $ids)->where('state', 'live')->groupBy('for_centre_id')->selectRaw('for_centre_id, sum(serious)::int as n')->pluck('n', 'for_centre_id');
        $talks = DB::table('hospital_talks')->whereIn('for_centre_id', $ids)->whereIn('id', DB::table('hospital_talks')->selectRaw('distinct on (for_centre_id) id')->orderBy('for_centre_id')->orderByDesc('created_at'))->get()->keyBy('for_centre_id');
        $promises = DB::table('hospital_promises')->whereIn('for_centre_id', $ids)->whereNull('done_at')->get()->groupBy('for_centre_id');

        return array_values(Centre::query()->whereKey($ids)->where('status', 'active')->orderBy('name')->orderBy('id')->get()->toBase()->map(function (Centre $c) use ($cares, $sums, $names, $help, $alarms, $calls, $talks, $promises, $serious, $today): array {
            [$sum, $h, $talk, $open] = [$sums->get($c->id), $help->get($c->id), $talks->get($c->id), $promises->get($c->id) ?? new Collection];
            $who = $cares->get($c->id)?->hq_member_id;
            // Somebody who has left HQ cares for nobody.
            $who = $who !== null && $names->has($who) ? $who : null;

            return [
                'id' => $c->id, 'name' => $c->name, 'careId' => $who, 'care' => $who === null ? null : $names[$who],
                'wards' => $sum === null ? null : ['live' => $sum->live, 'of' => $sum->wards, 'next' => $sum->next_on, 'stale' => Carbon::parse($sum->counted_at)->lt(now()->subHours($this->rules->number('staleHours')))],
                'open' => $h === null ? 0 : $h->n, 'urgent' => $h === null ? 0 : $h->urgent, 'waits' => $h?->since === null ? null : (int) Carbon::parse($h->since)->diffInMinutes(now()),
                'alarm' => $alarms->has($c->id), 'serious' => $serious[$c->id] ?? 0, 'calls' => $calls[$c->id] ?? 0,
                'talked' => $talk === null ? null : Carbon::parse($talk->created_at)->setTimezone(Country::of($c->country)->timezone)->toDateString(), 'next' => $talk?->next_on,
                'ours' => $open->where('who', 'we')->count(), 'theirs' => $open->where('who', 'hospital')->count(), 'late' => $open->where('who', 'we')->where('due_on', '<', $today)->count(),
            ];
        })->all());
    }

    /** @return array{times: list<array{id: string, day: int, from: int, until: int, who: string}>, duty: array{first: ?string, second: ?string}} */
    private function plan(Country $country): array
    {
        $names = HqMember::query()->get()->filter(fn (HqMember $m): bool => $m->may(HqAbility::HandleHelp))->pluck('name', 'id');
        $week = DutyWeek::query()->where('start', DutyWeek::current()->toDateString())->first();
        $duty = fn (?string $id): ?string => $id === null ? null : HqMember::query()->find($id)?->name;

        return [
            // Whoever has left, or may not help any more, answers nobody.
            'times' => array_values(DB::table('support_times')->whereNull('off_at')->whereIn('hq_member_id', $names->keys())->orderBy('weekday')->orderBy('from_minute')->orderBy('id')->get()->map(fn (stdClass $t): array => ['id' => $t->id, 'day' => $t->weekday, 'from' => $t->from_minute, 'until' => $t->until_minute, 'who' => (string) $names[$t->hq_member_id]])->all()),
            'duty' => ['first' => $duty($week?->first_id), 'second' => $duty($week?->second_id)],
        ];
    }

    /** @return list<array{id: string, name: string}> */
    private function people(): array
    {
        return array_values(HqMember::query()->orderBy('name')->orderBy('id')->get()->filter(fn (HqMember $m): bool => $m->may(HqAbility::HandleHelp))->map(fn (HqMember $m): array => ['id' => $m->id, 'name' => $m->name])->all());
    }

    private function time(Carbon $at, Country $country): string
    {
        return $at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i');
    }
}
