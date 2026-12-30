<?php

declare(strict_types=1);

namespace App\Quality;

use App\Access\Ability;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Checks\ChecksReport;
use App\Checks\Marks;
use App\Checks\PolicyReport;
use App\Checks\TaskLine;
use App\Country\Country;
use App\Patients\Patient;
use App\Safety\Incident;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** What each person sees of quality. Everybody: own tasks and lessons. The rest hangs on what somebody may do. */
final readonly class QualityReport
{
    private const int MONTHS = 6;

    public function __construct(private QualityRules $rules, private InfectionWatch $watch) {}

    /** The number next to the menu. */
    public function waiting(Centre $centre, StaffMember $me): int
    {
        $today = Country::of($centre->country)->today()->toDateString();
        $count = QualityTask::query()->where('for_id', $me->id)->whereNull('done_at')->count() + $this->unread($me)->count();

        if ($me->may(Ability::HandleSafety)) {
            $count += InfectionAlarm::query()->whereNull('over_at')->count() + QualityTask::query()->where('for_id', '<>', $me->id)->whereNull('done_at')->where('due_on', '<', $today)->count();
        }

        return $count + app(ChecksReport::class)->waiting($centre, $me) + ($me->may(Ability::SeeInfections) ? $this->toReport()->count() : 0);
    }

    /** @return array<string, mixed> */
    public function board(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $today = $country->today();
        $day = $today->toDateString();
        $lead = $me->may(Ability::HandleSafety);
        $looks = $me->may(Ability::LookAround);
        $names = $this->names();
        $tasks = QualityTask::query()->where(fn ($q) => $q->whereNull('done_at')->orWhere(fn ($q) => $q->whereNull('helped')->where('ask_on', '<=', $day))->orWhere('look', 'wait'))->when(! $lead, fn ($q) => $q->where('for_id', $me->id)->whereNull('done_at'))->orderBy('due_on')->orderBy('id')->limit(100)->get();
        $unread = $this->unread($me)->pluck('id')->all();
        $lessons = Lesson::query()->whereNull('gone_at')->where('created_at', '>', now()->subYear())->latest()->orderByDesc('id')->limit(20)->get();
        $readers = $lead ? LessonRead::query()->whereIn('lesson_id', $lessons->modelKeys())->toBase()->selectRaw('lesson_id, count(*) as n')->groupBy('lesson_id')->pluck('n', 'lesson_id') : collect();
        $lists = $looks ? $this->lists($today, $country) : [];

        return [
            'today' => $day, 'lead' => $lead, 'looks' => $looks, 'infections' => $lead || $me->may(Ability::SeeInfections),
            'tasks' => $this->tasks($tasks, $names, $day, $me), 'checks' => app(ChecksReport::class)->short($centre, $me),
            'lessons' => array_values($lessons->map(fn (Lesson $l): array => ['id' => $l->id, 'title' => $l->title, 'words' => $l->words, 'at' => $this->day($l->created_at, $country), 'read' => ! in_array($l->id, $unread, true), 'readers' => $lead ? (int) ($readers[$l->id] ?? 0) : null])->all()),
            'team' => $lead ? $this->team() : [], 'people' => $lead ? count($this->team()) : 0,
            'lists' => $lists,
            'numbers' => [
                'mine' => $tasks->where('for_id', $me->id)->whereNull('done_at')->count(), 'late' => $tasks->whereNull('done_at')->where('due_on', '<', $day)->count(), 'unread' => count($unread),
                'rounds' => count(array_filter($lists, fn (array $l): bool => $l['active'] && $l['late'])), 'alarms' => $lead ? InfectionAlarm::query()->whereNull('over_at')->count() : 0,
            ],
            'months' => $looks ? $this->months($today, $country) : null,
            'fails' => $looks ? $this->fails() : [],
            'causes' => $lead ? $this->causes() : [],
        ];
    }

    /** @return array<string, mixed> One list with its last rounds */
    public function list(CheckList $list, Centre $centre): array
    {
        $country = Country::of($centre->country);
        $names = $this->names();
        $rounds = CheckRound::query()->where('list_id', $list->id)->latest()->orderByDesc('id')->limit(12)->get();
        $marks = app(ChecksReport::class)->marksOf('round_id', $rounds->modelKeys());

        return [
            'photos' => app(Marks::class)->on($centre), 'list' => ['id' => $list->id, 'name' => $list->name, 'kind' => $list->kind, 'lines' => $list->lines, 'every' => $list->every, 'active' => $list->active],
            'places' => array_values(CheckRound::query()->where('list_id', $list->id)->where('created_at', '>', now()->subDays(180))->toBase()->distinct()->orderBy('place')->limit(12)->pluck('place')->all()),
            'rounds' => array_values($rounds->map(fn (CheckRound $r): array => [
                'marks' => $marks->get($r->id, []), 'no' => array_values(array_map(fn (array $a): array => ['key' => $a['key'], 'text' => $a['text']], array_filter($r->answers, fn (array $a): bool => ($a['answer'] ?? '') === 'no'))),
                'id' => $r->id, 'place' => $r->place, 'at' => $this->day($r->created_at, $country), 'by' => $names[$r->done_by] ?? '', 'good' => $r->good, 'seen' => $r->seen, 'words' => $r->words ?? '',
                'missing' => array_values(array_map(fn (array $a): string => $a['text'].(isset($a['seen'], $a['good']) ? ": {$a['good']} of {$a['seen']}" : ''), array_filter($r->answers, fn (array $a): bool => ($a['answer'] ?? '') === 'no' || ($a['good'] ?? 0) < ($a['seen'] ?? 0)))),
            ])->all()),
        ];
    }

    /** @return array<string, mixed> */
    public function infections(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $today = $country->today();
        $day = $today->toDateString();
        $sees = $me->may(Ability::SeeInfections);
        $kinds = InfectionKind::query()->orderBy('name')->get();
        $titles = $kinds->pluck('name', 'id');
        $names = $this->names();
        /** @var Collection<int, Infection> $rows */
        $rows = $sees ? Infection::query()->where(fn ($q) => $q->whereNull('over_on')->orWhere('over_on', '>', $today->copy()->subDays(30)->toDateString()))->orderByRaw('over_on is not null')->orderByDesc('began_on')->orderByDesc('id')->limit(100)->get()->toBase() : collect();
        $patients = Patient::query()->whereKey($rows->pluck('patient_id')->filter()->all())->get()->keyBy('id');
        $byName = $me->may(Ability::SeePatients);
        $open = Infection::query()->whereNull('over_on')->toBase()->selectRaw('count(*) as open, count(*) filter (where apart) as apart, count(*) filter (where "from" = \'here\') as here')->first();
        $first = $today->copy()->startOfWeek()->subWeeks(11);
        $weeks = array_map(fn (int $i): Carbon => $first->copy()->addWeeks($i), range(0, 11));
        $since = Infection::query()->where('wrong', false)->where('began_on', '>=', $first->toDateString())->toBase()->get(['began_on', 'from', 'place']);
        $in = fn (Carbon $w, bool $here): int => $since->filter(fn ($i): bool => $i->began_on >= $w->toDateString() && $i->began_on < $w->copy()->addWeek()->toDateString() && ($i->from === 'here') === $here)->count();

        return [
            'today' => $day, 'sees' => $sees, 'setUp' => $me->may(Ability::HandleSafety), 'team' => $me->may(Ability::HandleSafety) ? $this->team() : [], 'link' => $this->rules->all['infection']['link'],
            'numbers' => ['open' => (int) ($open->open ?? 0), 'apart' => (int) ($open->apart ?? 0), 'here' => (int) ($open->here ?? 0), 'report' => $this->toReport()->count()],
            'kinds' => array_values($kinds->map(fn (InfectionKind $k): array => ['id' => $k->id, 'name' => $k->name, 'least' => $k->least, 'days' => $k->days, 'report' => $k->report, 'active' => $k->active, ...$this->watch->compare($k, $day)])->all()),
            'alarms' => array_values(InfectionAlarm::query()->where(fn ($q) => $q->whereNull('over_at')->orWhere('over_at', '>', now()->subDays(90)))->orderByRaw('over_at is not null')->latest()->limit(20)->get()->map(fn (InfectionAlarm $a): array => ['id' => $a->id, 'kind' => $titles[$a->kind_id] ?? '', 'count' => $a->count, 'usual' => $a->usual / 10, 'at' => $this->day($a->created_at, $country), 'over' => $a->over_at === null ? null : ['by' => $names[$a->over_by] ?? '', 'at' => $this->day($a->over_at, $country), 'words' => (string) $a->words]])->all()),
            'rows' => array_values($rows->map(function (Infection $i) use ($patients, $byName, $titles, $names, $country): array {
                $p = $i->patient_id === null ? null : $patients->get($i->patient_id);
                $due = $i->report === 0 ? null : $i->created_at->copy()->addHours($i->report);

                return [
                    'id' => $i->id, 'kind' => $titles[$i->kind_id] ?? '', 'who' => $i->who, 'name' => $p === null ? '' : ($byName ? $p->name() : "File {$p->file_number}"), 'patient' => $byName ? $p?->id : null, 'began' => $i->began_on, 'sure' => $i->sure, 'from' => $i->from, 'place' => $i->place, 'apart' => $i->apart, 'words' => $i->words ?? '',
                    'report' => $due === null ? null : ['until' => $due->copy()->setTimezone($country->timezone)->format('j M, H:i'), 'late' => $i->reported_at === null && $due->isPast(), 'done' => $i->reported_at === null ? null : ['by' => $names[$i->reported_by] ?? '', 'at' => $this->day($i->reported_at, $country), 'number' => $i->report_number ?? '']],
                    'by' => $names[$i->made_by] ?? '', 'over' => $i->over_on, 'wrong' => $i->wrong,
                ];
            })->all()),
            'weeks' => ['labels' => array_map(fn (Carbon $w): string => $w->format('j M'), $weeks), 'here' => array_map(fn (Carbon $w): int => $in($w, true), $weeks), 'other' => array_map(fn (Carbon $w): int => $in($w, false), $weeks)],
            'places' => array_values($since->filter(fn ($i): bool => $i->place !== '')->countBy('place')->sortDesc()->take(6)->map(fn (int $n, string $p): array => ['name' => $p, 'value' => $n])->all()),
        ];
    }

    /** @return array<string, mixed> What the page of an incident shows next to its steps */
    public function incident(Incident $incident, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $names = $this->names();
        $day = $country->today()->toDateString();
        $same = Incident::query()->whereKeyNot($incident->id)->where('kind', $incident->kind)->where('created_at', '>', now()->subDays($this->rules->number('seenBeforeDays')))->latest()->limit(200)->get(['id', 'number', 'day', 'causes', 'stage']);
        $lesson = Lesson::query()->where('incident_id', $incident->id)->whereNull('gone_at')->first();

        return [
            'causes' => $incident->causes, 'team' => $this->team(),
            'tasks' => $this->tasks(QualityTask::query()->where('incident_id', $incident->id)->orderBy('due_on')->orderBy('id')->get(), $names, $day, $me),
            'before' => ['kind' => $same->count(), 'same' => array_values($same->filter(fn (Incident $i): bool => array_intersect($i->causes, $incident->causes) !== [])->take(6)->map(fn (Incident $i): array => ['id' => $i->id, 'number' => $i->number, 'day' => $i->day, 'open' => $i->stage !== 'closed'])->all())],
            'lesson' => $lesson === null ? null : ['id' => $lesson->id, 'title' => $lesson->title],
        ];
    }

    /** @return list<string> Infections of this patient for which somebody said: keep away from others */
    public function apart(Patient $patient): array
    {
        $ids = Infection::query()->where(['patient_id' => $patient->id, 'apart' => true])->whereNull('over_on')->pluck('kind_id');

        return array_values(InfectionKind::query()->whereKey($ids->all())->orderBy('name')->pluck('name')->all());
    }

    /** @return Collection<int, Infection> Has to go to the authority, and nobody said that it did */
    private function toReport(): Collection
    {
        return Infection::query()->where('report', '>', 0)->whereNull('reported_at')->where('wrong', false)->get(['id']);
    }

    /** @return Collection<int, Lesson> Since this person works here */
    private function unread(StaffMember $me): Collection
    {
        return Lesson::query()->whereNull('gone_at')->where('created_at', '>=', now()->subYear()->max($me->created_at ?? now()->subYear()))->whereNotIn('id', LessonRead::query()->where('staff_member_id', $me->id)->select('lesson_id'))->get(['id']);
    }

    /** @return list<array<string, mixed>> */
    private function lists(Carbon $today, Country $country): array
    {
        $last = CheckRound::query()->toBase()->selectRaw('distinct on (list_id) list_id, created_at, good, seen, place')->orderBy('list_id')->orderByDesc('created_at')->get()->keyBy('list_id');

        return array_values(CheckList::query()->orderByDesc('active')->orderBy('name')->get()->map(function (CheckList $l) use ($last, $today, $country): array {
            $r = $last->get($l->id);
            $on = $r === null ? null : Carbon::parse($r->created_at)->setTimezone($country->timezone)->toDateString();
            $next = $on === null ? $today->toDateString() : Carbon::parse($on)->addDays($l->every)->toDateString();

            return ['id' => $l->id, 'name' => $l->name, 'kind' => $l->kind, 'every' => $l->every, 'active' => $l->active, 'last' => $on, 'place' => $r->place ?? '', 'percent' => $r === null ? null : (int) round(100 * $r->good / max(1, $r->seen)), 'next' => $next, 'late' => $next <= $today->toDateString()];
        })->all());
    }

    /** @return array{labels: list<string>, fine: list<int>} Percent of all rounds. A month without a round is left out: it is not zero */
    private function months(Carbon $today, Country $country): array
    {
        $first = $today->copy()->startOfMonth()->subMonths(self::MONTHS - 1);
        $rows = CheckRound::query()->where('created_at', '>=', Carbon::parse($first->toDateString(), $country->timezone)->utc())->toBase()
            ->selectRaw("to_char(created_at at time zone ?, 'YYYY-MM') as month, sum(good) as good, sum(seen) as seen", [$country->timezone])->groupBy('month')->orderBy('month')->get();

        return ['labels' => array_values($rows->map(fn ($r): string => Carbon::parse("{$r->month}-01")->format('M'))->all()), 'fine' => array_values($rows->map(fn ($r): int => (int) round(100 * $r->good / max(1, (int) $r->seen)))->all())];
    }

    /** @return list<array{name: string, value: int, note: string}> The lines that were not fine most often in 90 days */
    private function fails(): array
    {
        $count = [];

        foreach (CheckRound::query()->where('created_at', '>', now()->subDays(90))->limit(500)->get(['answers']) as $round) {
            foreach ($round->answers as $a) {
                $bad = isset($a['seen']) ? $a['seen'] - ($a['good'] ?? 0) : (int) (($a['answer'] ?? '') === 'no');
                $bad > 0 && $count[$a['text']] = ($count[$a['text']] ?? 0) + $bad;
            }
        }

        arsort($count);

        return array_map(fn (string $name, int $n): array => ['name' => $name, 'value' => $n, 'note' => $n === 1 ? 'once' : "{$n} times"], array_map(strval(...), array_slice(array_keys($count), 0, 6)), array_slice(array_values($count), 0, 6));
    }

    /** @return list<array{name: string, value: int}> */
    private function causes(): array
    {
        $count = Incident::query()->where('created_at', '>', now()->subDays($this->rules->number('seenBeforeDays')))->get(['causes'])->flatMap(fn (Incident $i): array => $i->causes)->countBy()->sortDesc();

        return array_values($count->map(fn (int $n, string $key): array => ['name' => $this->rules->causes()[$key] ?? $key, 'value' => $n])->all());
    }

    /**
     * @param  Collection<int, QualityTask>  $tasks
     * @param  Collection<string, string>  $names
     * @return list<array<string, mixed>>
     */
    private function tasks(Collection $tasks, Collection $names, string $today, StaffMember $me): array
    {
        $ids = array_values($tasks->map(fn (QualityTask $t): string => $t->id)->all());
        $marks = app(ChecksReport::class)->marksOf('task_id', $ids);
        $lines = TaskLine::query()->whereIn('task_id', $ids)->orderBy('id')->get()->toBase()->groupBy('task_id');
        $judges = $me->may(Ability::HandleSafety);
        $alone = $judges && PolicyReport::alone($me);

        return array_values($tasks->map(fn (QualityTask $t): array => [
            ...$this->task($t, $names, $today, $me), 'photo' => $t->want_photo, 'look' => $t->look, 'mayLook' => $judges && $t->look === 'wait' && ($alone || $t->done_by !== $me->id), 'marks' => $marks->get($t->id, []),
            'lines' => array_values(($lines->get($t->id) ?? collect())->map(fn (TaskLine $l): string => "{$l->words} ({$names->get($l->by_id)})")->all()),
        ])->all());
    }

    /**
     * @param  Collection<string, string>  $names
     * @return array<string, mixed>
     */
    private function task(QualityTask $t, Collection $names, string $today, StaffMember $me): array
    {
        return [
            'id' => $t->id, 'title' => $t->title, 'who' => $names[$t->for_id] ?? '', 'mine' => $t->for_id === $me->id, 'due' => $t->due_on, 'late' => $t->done_at === null && $t->due_on < $today, 'from' => $names[$t->made_by] ?? '', 'about' => match (true) {
                $t->incident_id !== null => 'incident', $t->alarm_id !== null => 'infection', $t->round_id !== null => 'round', $t->risk_id !== null => 'risk', $t->practice_id !== null => 'practice', $t->pilot_id !== null => 'pilot', default => ''
            },
            'incident' => $me->may(Ability::HandleSafety) ? $t->incident_id : null, 'done' => $t->done_at === null ? null : ['by' => $names[$t->done_by] ?? '', 'note' => (string) $t->note], 'ask' => $t->done_at !== null && $t->look !== 'wait' && $t->helped === null && $t->ask_on !== null && $t->ask_on <= $today, 'helped' => $t->helped,
        ];
    }

    /** @return list<array{id: string, name: string}> */
    public function team(): array
    {
        return array_values(StaffMember::query()->where('status', 'active')->orderBy('name')->get()->map(fn (StaffMember $m): array => ['id' => $m->id, 'name' => $m->name])->all());
    }

    /** @return Collection<string, string> */
    private function names(): Collection
    {
        return StaffMember::query()->get()->mapWithKeys(fn (StaffMember $m): array => [$m->id => $m->name]);
    }

    private function day(Carbon $at, Country $country): string
    {
        return $at->copy()->setTimezone($country->timezone)->toDateString();
    }
}
