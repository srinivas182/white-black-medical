<?php

declare(strict_types=1);

namespace App\Inbox;

use App\Access\Ability;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\FollowUps\FollowDesk;
use App\FollowUps\FollowReport;
use App\FollowUps\HandOrder;
use App\FollowUps\StoryOrders;
use App\Imaging\ImageBook;
use App\Imaging\ReadReport;
use App\Lab\BenchReport;
use App\Lab\LabBench;
use App\Lab\LabRules;
use App\Lab\LabWork;
use App\Plain\PlainDesk;
use App\Plain\PlainReport;
use App\Updates\Updates;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Everything about results that waits for one person, in one list. It owns nothing: each line comes from the page that knows it,
 * and is done there. So the list and those pages can never say two different things.
 */
final readonly class ResultInbox
{
    /** What comes first */
    private const array RANK = ['now' => 0, 'odd' => 1, 'question' => 2, 'result' => 3, 'report' => 4, 'tell' => 5, 'unopened' => 6];

    public function __construct(private InboxRules $rules, private LabRules $lab, private Updates $updates, private BenchReport $bench, private PlainReport $plain, private PlainDesk $plainDesk, private ReadReport $pictures, private HandOrder $order) {}

    public function on(Centre $centre): bool
    {
        return $this->updates->has(StandIns::UPDATE, $centre) && $this->updates->has(LabBench::UPDATE, $centre);
    }

    /** Whoever may read results. The laboratory has a page of its own. */
    public static function mayOpen(StaffMember $me): bool
    {
        return $me->may(Ability::OrderTests) && $me->may(Ability::SeePatients);
    }

    /** For the menu. */
    public function waiting(Centre $centre, StaffMember $me): int
    {
        $for = array_keys($this->standsInFor($me, Country::of($centre->country)));
        $plain = $me->may(Ability::ShowResults) && $this->plainDesk->on($centre);

        return $this->bench->unread($me, $for)
            + ($this->updates->has(ImageBook::UPDATE, $centre) ? $this->pictures->toRead($centre, $me, $for) : 0)
            + ($plain ? $this->plain->waiting($me, $for) + $this->plain->notTold([$me->id, ...$for])->count() : 0);
    }

    /** @return array<string, mixed> */
    public function page(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $names = StaffMember::query()->pluck('name', 'id');
        $for = $this->standsInFor($me, $country);
        $rows = $this->rows($centre, $me, $country, array_keys($for));
        $many = fn (string ...$kinds): int => count(array_filter($rows, fn (array $r): bool => in_array($r['kind'], $kinds, true)));
        $follow = $me->may(Ability::FollowUp) && $this->updates->has(FollowDesk::UPDATE, $centre);
        $today = $country->today()->toDateString();

        return [
            'rows' => array_slice($rows, 0, $this->rules->mostRows), 'all' => count($rows), 'today' => $today,
            'numbers' => ['now' => $many('now'), 'fresh' => $many('odd', 'result', 'report'), 'questions' => $many('question'), 'tell' => $many('tell', 'unopened')],
            'standing' => array_map(fn (string $id): string => (string) $names->get($id), array_keys($for)),
            'stands' => array_values(ResultStandIn::query()->whereNull('ended_at')->where('last_day', '>=', $today)->orderBy('first_day')->orderBy('id')->limit(40)->get()->map(fn (ResultStandIn $s): array => [
                'id' => $s->id, 'who' => (string) $names->get($s->staff_id), 'cover' => (string) $names->get($s->cover_id), 'first' => $s->first_day, 'last' => $s->last_day, 'now' => $s->first_day <= $today, 'may' => StandIns::mayEnd($s, $me), 'mine' => $s->staff_id === $me->id,
            ])->all()),
            'people' => $this->people($country), 'others' => $me->may(Ability::ManageTeam), 'me' => $me->id,
            'remember' => $follow ? app(FollowReport::class)->people() : null,
            'readDays' => $this->lab->readDays, 'weeks' => $this->weeks($me, $country), 'hours' => $this->hours($me),
        ];
    }

    /** @return array<string, mixed> One result, opened in the list. That is written down like opening its page */
    public function look(LabWork $work, Centre $centre, StaffMember $me): array
    {
        $page = $this->bench->work($work, $centre, $me, true);
        /** @var list<array{values: list<array<string, string>>, words: string, counts: bool, paper: mixed}> $versions */
        $versions = $page['versions'];
        $now = array_values(array_filter($versions, fn (array $v): bool => $v['counts']))[0] ?? null;

        return ['id' => $work->id, 'test' => $work->test, 'version' => $work->version, 'born' => $page['born'], 'sex' => $page['sex'], 'reason' => $page['reason'], 'values' => $now['values'] ?? [], 'words' => $now['words'] ?? '', 'before' => $page['before'], 'signs' => $page['signs'], 'again' => $work->doubt || $work->state !== 'out', 'call' => $work->call === 'open', 'paper' => ($now['paper'] ?? null) !== null];
    }

    /**
     * Colleagues who are away today, and whose results come to this person.
     *
     * @return array<string, string> Id, and why
     */
    public function standsInFor(StaffMember $me, Country $country): array
    {
        $found = [];

        foreach ($this->order->away($country) as $id) {
            $first = $id === $me->id ? null : $this->order->line($id, $country, [Ability::OrderTests, Ability::ShowResults])->first();
            $first !== null && $first['who']->id === $me->id && $found[$id] = $first['why'];
        }

        return $found;
    }

    /**
     * @param  list<string>  $for
     * @return list<array<string, mixed>>
     */
    private function rows(Centre $centre, StaffMember $me, Country $country, array $for): array
    {
        $rows = [];
        $names = StaffMember::query()->pluck('name', 'id');
        $day = fn (mixed $at): string => Carbon::parse($at)->setTimezone($country->timezone)->format('Y-m-d H:i');
        // For whom: empty when it is an own one.
        $who = fn (string $id): string => $id === $me->id ? '' : (string) $names->get($id);
        $line = fn (string $kind, LabWork $w, Carbon $since, string $for, array $more = []): array => [
            'key' => "{$kind}-{$w->id}", 'kind' => $kind, 'id' => $w->id, 'patientId' => $w->patient->merged_into ?? $w->patient_id, 'patient' => $w->patient->name(), 'phone' => $w->patient->phone, 'what' => $w->careful ? StoryOrders::CAREFUL : $w->test, 'careful' => $w->careful, 'odd' => ! $w->careful && $w->flag !== '', 'at' => $day($since), 'minutes' => (int) $since->diffInMinutes(now()), 'for' => $who($for), 'words' => '', 'version' => $w->version, 'late' => false, 'holder' => '', ...$more,
        ];

        foreach ($this->bench->mail($me, $for)->with(['patient' => fn ($q) => $q->withoutGlobalScope('real')])->orderBy('released_at')->orderBy('id')->limit(200)->get() as $w) {
            $since = $w->released_at ?? $w->came_at;
            $rows[] = $line($w->call === 'open' ? 'now' : ($w->flag !== '' && ! $w->careful ? 'odd' : 'result'), $w, $since, $w->ordered_by, ['late' => $since->lt(now()->subDays($this->lab->readDays)), 'holder' => $w->call === 'open' && $w->holder_id !== $me->id ? (string) $names->get((string) $w->holder_id) : '']);
        }

        if ($me->may(Ability::ShowResults) && $this->plainDesk->on($centre)) {
            foreach ($this->plain->forInbox($me, $for) as [$kind, $w, $since, $by, $words, $late]) {
                $rows[] = $line($kind, $w, $since, $by, ['words' => $words, 'late' => $late]);
            }
        }

        if ($this->updates->has(ImageBook::UPDATE, $centre)) {
            foreach ($this->pictures->fresh($centre, $me, $for) as $r) {
                $since = now()->subMinutes($r['since']);
                $rows[] = ['key' => "report-{$r['id']}", 'kind' => $r['call'] ? 'now' : 'report', 'picture' => true, 'id' => $r['id'], 'patientId' => $r['patientId'], 'patient' => $r['patient'], 'phone' => null, 'what' => $r['exam'].($r['side'] === '' ? '' : ", {$r['side']}"), 'careful' => false, 'odd' => false, 'at' => $day($since), 'minutes' => $r['since'], 'for' => $who($r['orderedBy']), 'words' => $r['conclusion'], 'version' => $r['version'], 'late' => false, 'holder' => $r['call'] && ! $r['mine'] ? $r['holder'] : ''];
            }
        }

        usort($rows, fn (array $a, array $b): int => [self::RANK[$a['kind']], $a['late'] ? 0 : 1, -$a['minutes'], $a['key']] <=> [self::RANK[$b['kind']], $b['late'] ? 0 : 1, -$b['minutes'], $b['key']]);

        return $rows;
    }

    /** @return list<array{id: string, name: string, doctor: bool, away: bool}> Who can stand in */
    private function people(Country $country): array
    {
        $away = $this->order->away($country);

        return array_values(StaffMember::query()->where('status', 'active')->orderBy('id')->get()->sortBy('name')->filter(self::mayOpen(...))->map(fn (StaffMember $m): array => ['id' => $m->id, 'name' => $m->name, 'doctor' => $m->may(Ability::ShowResults), 'away' => in_array($m->id, $away, true)])->all());
    }

    /** @return array{labels: list<string>, inTime: list<int>, late: list<int>, open: list<int>} Results that this person ordered, by the week when they came out */
    private function weeks(StaffMember $me, Country $country): array
    {
        $from = Carbon::now($country->timezone)->startOfWeek()->subWeeks($this->rules->weeks - 1);
        $rows = DB::table('lab_works')->where('ordered_by', $me->id)->whereNotNull('released_id')->where('released_at', '>=', $from->copy()->utc())
            ->selectRaw("date_trunc('week', released_at at time zone ?)::date as week, count(*) filter (where seen_at <= released_at + make_interval(days => ?)) as good, count(*) filter (where seen_at > released_at + make_interval(days => ?)) as late, count(*) filter (where seen_at is null) as open", [$country->timezone, $this->lab->readDays, $this->lab->readDays])->groupByRaw('1')->get()->keyBy('week');
        $weeks = array_map(fn (int $i): Carbon => $from->copy()->addWeeks($i), range(0, $this->rules->weeks - 1));
        $of = fn (string $what): array => array_map(fn (Carbon $w): int => (int) (((array) $rows->get($w->toDateString()))[$what] ?? 0), $weeks);

        return ['labels' => array_map(fn (Carbon $w): string => $w->format('j M'), $weeks), 'inTime' => $of('good'), 'late' => $of('late'), 'open' => $of('open')];
    }

    /** The middle time from "out" to "read" in 30 days. Null: nothing was read. */
    private function hours(StaffMember $me): ?int
    {
        $minutes = DB::table('lab_works')->where('ordered_by', $me->id)->whereNotNull('seen_at')->where('released_at', '>=', now()->subDays(30))->selectRaw('percentile_disc(0.5) within group (order by extract(epoch from seen_at - released_at)) / 60 as m')->value('m');

        return $minutes === null ? null : max(0, (int) round((float) $minutes / 60));
    }
}
