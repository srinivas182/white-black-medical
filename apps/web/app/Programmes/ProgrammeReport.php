<?php

declare(strict_types=1);

namespace App\Programmes;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Booking\CareLink;
use App\Booking\LinkedFiles;
use App\Care\CareBook;
use App\Care\WhoSaidYes;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Diary\Visit;
use App\Identity\Account;
use App\Patients\Patient;
use App\Shelf\ShelfBook;
use App\Shelf\ShelfReport;
use App\Updates\Updates;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** What the care team sees about programmes, and what a patient sees of the own one. */
final readonly class ProgrammeReport
{
    public function __construct(private ProgrammeRules $rules, private ProgrammeBook $book, private Updates $updates, private ActivityLog $log, private LinkedFiles $files) {}

    /** For the menu: patients who are late and have no visit. */
    public function waiting(Centre $centre): int
    {
        return count(array_filter($this->rows($centre), fn (array $r): bool => $r['state'] === 'late' && $r['booked'] === null));
    }

    /** @return array<string, mixed> */
    public function board(Centre $centre): array
    {
        $today = Country::of($centre->country)->today();
        $rows = $this->rows($centre);
        $count = fn (string $state): int => count(array_filter($rows, fn (array $r): bool => $r['state'] === $state));
        $plans = CarePlan::query()->where('state', 'on')->get(['id', 'centre_id', 'kind']);
        $kinds = $plans->countBy(fn (CarePlan $p): string => $p->kind);
        [$weeks, $months] = [['labels' => [], 'values' => []], ['labels' => [], 'inTime' => [], 'after' => []]];
        $due = PlanStep::query()->toBase()->join('care_plans as p', 'p.id', '=', 'care_plan_steps.plan_id')->where(['care_plan_steps.state' => 'open', 'p.state' => 'on'])
            ->whereBetween('due_on', [$today->copy()->startOfWeek()->toDateString(), $today->copy()->startOfWeek()->addWeeks(8)->subDay()->toDateString()])->pluck('due_on')->countBy(fn (mixed $d): string => Carbon::parse((string) $d)->startOfWeek()->toDateString());

        for ($i = 0; $i < 8; $i++) {
            $week = $today->copy()->startOfWeek()->addWeeks($i);
            $weeks['labels'][] = $week->format('j M');
            $weeks['values'][] = (int) $due->get($week->toDateString(), 0);
        }

        $first = $today->copy()->startOfMonth()->subMonths(5);
        // Only what was done here in its time or after it. What was copied from a booklet says nothing about us.
        $done = PlanStep::query()->toBase()->where('state', 'done')->where('done_on', '>=', $first->toDateString())->whereRaw('done_on >= (created_at::date - 1)')->selectRaw("to_char(done_on, 'YYYY-MM') as month, count(*) filter (where done_on <= late_on) as good, count(*) filter (where done_on > late_on) as after")->groupBy('month')->get()->keyBy('month');

        for ($i = 0; $i < 6; $i++) {
            $month = $first->copy()->addMonths($i);
            $months['labels'][] = $month->format('M');
            $months['inTime'][] = (int) ($done->get($month->format('Y-m'))->good ?? 0);
            $months['after'][] = (int) ($done->get($month->format('Y-m'))->after ?? 0);
        }

        $all = array_sum($months['inTime']) + array_sum($months['after']);

        return [
            'rows' => $rows,
            'numbers' => ['on' => $plans->count(), 'due' => $count('due'), 'late' => $count('late'), 'booklet' => $count('booklet'), 'lost' => count(array_filter($rows, fn (array $r): bool => $r['lost'])), 'booked' => count(array_filter($rows, fn (array $r): bool => $r['booked'] !== null)), 'inTime' => $all === 0 ? null : (int) round(100 * array_sum($months['inTime']) / $all)],
            'weeks' => $weeks, 'months' => $months, 'full' => count($rows) >= $this->rules->number('mostRows'),
            'kinds' => array_values(array_map(fn (array $k): array => ['key' => $k['key'], 'title' => $k['title'], 'area' => $k['area'], 'value' => (int) $kinds->get($k['key'], 0)], $this->rules->kinds)),
            'calls' => $this->rules->calls(), 'approved' => $this->rules->approved(), 'version' => $this->rules->version(), 'lostAfter' => $this->rules->number('lostAfterDays'),
        ];
    }

    /** @return list<array<string, mixed>> One line per plan that needs somebody, the latest first */
    private function rows(Centre $centre): array
    {
        $country = Country::of($centre->country);
        $today = $country->today()->toDateString();
        $steps = PlanStep::query()->with('plan')->whereHas('plan', fn ($q) => $q->where('state', 'on'))->where('state', 'open')->where('from_on', '<=', $today)->orderBy('late_on')->orderBy('id')->limit($this->rules->number('mostRows') * 3)->get()->groupBy('plan_id')->take($this->rules->number('mostRows'));
        $people = Patient::query()->withoutGlobalScope('real')->whereKey($steps->map(fn (Collection $s): string => $s->firstOrFail()->patient_id)->unique()->values())->get()->keyBy('id');
        $booked = $this->booked(array_values(array_map(strval(...), $people->modelKeys())), $country);
        $calls = PlanLine::query()->whereIn('plan_id', $steps->keys())->where('kind', 'called')->orderBy('id')->get()->keyBy('plan_id');
        $rows = [];

        foreach ($steps as $open) {
            $step = $open->firstOrFail();
            $plan = $step->plan;
            $patient = $people[$step->patient_id];
            $about = $this->rules->kinds[$plan->kind];
            $days = (int) Carbon::parse($step->late_on)->diffInDays(Carbon::parse($today), false);
            $state = $plan->ready ? $step->now($today) : 'booklet';
            $call = $calls->get($plan->id);
            $visit = $booked[$patient->id] ?? null;
            $rows[] = [
                'id' => $plan->id, 'patientId' => $patient->merged_into ?? $patient->id, 'patient' => $patient->name(), 'number' => $patient->file_number, 'phone' => $patient->phone, 'kind' => $plan->kind, 'title' => $about['title'], 'area' => $about['area'],
                'step' => $this->title($plan->kind, $step), 'more' => $open->count() - 1, 'due' => $step->due_on, 'state' => $state, 'days' => max(0, $days),
                'lost' => $state === 'late' && $visit === null && $days > $this->rules->number('lostAfterDays'), 'booked' => $visit,
                'called' => $call === null ? null : ['words' => $call->words, 'at' => $call->created_at->copy()->setTimezone($country->timezone)->toDateString(), 'by' => $call->actor],
            ];
        }

        return $rows;
    }

    /**
     * @param  list<string>  $patients
     * @return array<string, string> Next booked day per patient
     */
    private function booked(array $patients, Country $country): array
    {
        $days = [];

        foreach (Visit::query()->whereIn('patient_id', $patients)->where('state', 'booked')->where('starts_at', '>', now())->orderByDesc('starts_at')->get(['id', 'centre_id', 'patient_id', 'starts_at']) as $v) {
            $days[$v->patient_id] = $v->starts_at->copy()->setTimezone($country->timezone)->toDateString();
        }

        return $days;
    }

    /** @return array<string, mixed> To put somebody on a programme */
    public function form(Patient $patient, Centre $centre): array
    {
        $on = CarePlan::query()->whereIn('patient_id', CareBook::files($patient))->where('state', 'on')->get()->map(fn (CarePlan $p): string => $p->kind)->all();
        $age = (int) Carbon::parse($patient->birth_date)->age;

        return [
            'patient' => $this->who($patient), 'young' => $age < WhoSaidYes::FROM, 'on' => array_values($on), 'plans' => $this->of($patient, $centre), 'approved' => $this->rules->approved(), 'version' => $this->rules->version(),
            'kinds' => array_values(array_map(fn (array $k): array => [
                'key' => $k['key'], 'title' => $k['title'], 'area' => $k['area'], 'base' => $k['base'], 'about' => $k['about'], 'remind' => $k['remind'], 'app' => $k['app'], 'sources' => $k['sources'],
                'steps' => array_map(fn (array $s): string => $s['title'], $k['steps'] ?? []), 'tasks' => array_map(fn (array $t): array => ['key' => $t['key'], 'title' => $t['title'], 'months' => $t['months'], 'first' => $t['first']], $k['tasks'] ?? []),
            ], array_filter($this->rules->kinds, fn (array $k): bool => match ($k['key']) {
                // Only what can fit. The rest would be a wrong tap.
                'pregnancy', 'afterbirth' => $patient->sex !== 'male' && $age >= 10 && $age < 60, 'vaccines' => $age < 13, default => $age >= 13,
            }))),
        ];
    }

    /** @return array<string, mixed> */
    public function file(CarePlan $plan, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $today = $country->today()->toDateString();
        $patient = $plan->patient()->withoutGlobalScope('real')->firstOrFail();
        $about = $this->rules->kinds[$plan->kind];
        $names = StaffMember::query()->get()->keyBy('id');
        $shelf = $plan->kind === 'vaccines' && $me->may(Ability::SeeShelf) && $this->updates->has(ShelfBook::UPDATE, $centre) ? app(ShelfReport::class)->toUse($centre, $me) : null;
        $this->log->centreOnce($me, 'plan.read', ['person' => $patient->name()], $patient->id);

        return [
            'id' => $plan->id, 'kind' => $plan->kind, 'title' => $about['title'], 'area' => $about['area'], 'about' => $about['about'], 'sources' => $about['sources'], 'version' => $plan->version, 'approved' => $this->rules->approved(),
            'patient' => $this->who($patient), 'state' => $plan->state, 'ended' => $plan->ended === null ? null : ['title' => $this->rules->stops($plan->kind)[$plan->ended['why']]['title'] ?? 'Ended', 'words' => $plan->ended['words'], 'at' => $plan->ended_at?->copy()->setTimezone($country->timezone)->toDateString()],
            'base' => $plan->base, 'baseTitle' => $about['base'], 'moved' => $plan->kind === 'vaccines' && $plan->base !== $patient->birth_date ? $patient->birth_date : null, 'ready' => $plan->ready, 'counts' => isset($about['steps']) && $plan->kind !== 'vaccines',
            'agreed' => $plan->agreed, 'remind' => $plan->remind, 'inApp' => $plan->in_app, 'mayWrite' => $patient->messages === 'yes' && $patient->phone !== null, 'booked' => $this->booked([$patient->id], $country)[$patient->id] ?? null,
            'steps' => array_values($plan->steps()->get()->filter(fn (PlanStep $s): bool => $s->state !== 'gone' || $s->every === 0)->map(fn (PlanStep $s): array => [
                'id' => $s->id, 'title' => $this->title($plan->kind, $s), 'every' => $s->every, 'from' => $s->from_on, 'due' => $s->due_on, 'late' => $s->late_on, 'state' => $s->now($today), 'done' => $s->done_on, 'by' => $names->get((string) $s->done_by)?->name,
                'words' => $s->result['words'] ?? '', 'doses' => $this->doses($plan, $s),
            ])->all()),
            'stock' => $shelf, 'whys' => $this->rules->whys(), 'calls' => $this->rules->calls(), 'stops' => array_map(fn (string $k, array $s): array => ['key' => $k, 'title' => $s['title'], 'quiet' => $s['quiet'] ?? false], array_keys($s = $this->rules->stops($plan->kind)), $s),
            'lines' => array_values($plan->lines()->limit(60)->get()->map(fn (PlanLine $l): array => ['id' => $l->id, 'kind' => $l->kind, 'words' => $l->words, 'by' => $l->actor, 'at' => $l->created_at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i')])->all()),
        ];
    }

    private function title(string $kind, PlanStep $step): string
    {
        return $this->rules->step($kind, $step->name)['title'].(isset($step->result['only']) ? ', what was missing' : '');
    }

    /** @return list<array{key: string, title: string, fits: ?string, stop: bool, how: ?string, day: ?string, batch: string, why: string}> */
    private function doses(CarePlan $plan, PlanStep $step): array
    {
        $wanted = $step->result['only'] ?? $this->rules->step($plan->kind, $step->name)['doses'] ?? [];

        if ($wanted === []) {
            return [];
        }

        $given = $step->state === 'open' ? $this->book->given($plan) : [];
        $today = Country::of(config()->string('platform.country'))->today()->toDateString();

        return array_map(function (string $key) use ($plan, $step, $given, $today): array {
            $fits = $step->state === 'open' ? $this->rules->fits($key, $plan->base, $today, $given) : ['stop' => null, 'ask' => null];
            $was = $step->result['doses'][$key] ?? null;

            return ['key' => $key, 'title' => $this->rules->doses[$key]['title'], 'fits' => $fits['stop'] ?? $fits['ask'], 'stop' => $fits['stop'] !== null, 'how' => $was['how'] ?? null, 'day' => $was['day'] ?? null, 'batch' => $was['batch'] ?? '', 'why' => $was['why'] ?? ''];
        }, $wanted);
    }

    /** @return list<array{id: string, title: string, area: string, state: string, next: ?string}> For the page of the patient at the centre */
    public function of(Patient $patient, Centre $centre): array
    {
        $today = Country::of($centre->country)->today()->toDateString();

        return array_values(CarePlan::query()->whereIn('patient_id', CareBook::files($patient))->latest()->get()->map(function (CarePlan $p) use ($today): array {
            $next = $p->steps()->where('state', 'open')->first();

            return ['id' => $p->id, 'title' => $this->rules->kinds[$p->kind]['title'], 'area' => $this->rules->kinds[$p->kind]['area'], 'state' => $p->state === 'ended' ? 'ended' : ($p->ready ? $next?->now($today) ?? 'done' : 'booklet'), 'next' => $next?->due_on];
        })->all());
    }

    /**
     * What comes next, in the app of the patient. Only for whom the account may see everything, and only what the care team let stand there.
     *
     * @return list<array<string, mixed>>
     */
    public function mine(Account $account): array
    {
        $plans = [];

        foreach (CareLink::query()->with('person')->whereIn('person_id', $account->people()->select('id'))->get() as $link) {
            if (! $link->seesAll()) {
                continue;
            }

            $found = $this->files->inside($link, function (Centre $centre) use ($link): array {
                if (! $this->updates->has(ProgrammeBook::UPDATE, $centre)) {
                    return [];
                }

                $country = Country::of($centre->country);
                $today = $country->today()->toDateString();
                $patient = Patient::query()->find($link->patient_id);

                return $patient === null ? [] : array_values(CarePlan::query()->whereIn('patient_id', CareBook::files($patient))->where(['state' => 'on', 'in_app' => true, 'ready' => true])->oldest()->get()->map(function (CarePlan $p) use ($centre, $link, $country, $today): array {
                    $about = $this->rules->kinds[$p->kind];
                    $steps = $p->steps()->whereIn('state', ['open', 'done'])->get();

                    return [
                        'id' => $p->id, 'who' => $link->person->first_name, 'centre' => $centre->name, 'centreId' => $centre->id, 'title' => $about['mine'], 'area' => $about['area'], 'booked' => $this->booked([$p->patient_id], $country)[$p->patient_id] ?? null,
                        'done' => $steps->where('state', 'done')->count(), 'all' => isset($about['steps']) ? $steps->count() : null,
                        'steps' => array_map(fn (PlanStep $s): array => ['id' => $s->id, 'title' => $this->rules->step($p->kind, $s->name)['mine'], 'day' => $s->done_on ?? $s->due_on, 'state' => $s->now($today)], [...$steps->where('state', 'done')->sortBy('done_on')->slice(-2)->values()->all(), ...$steps->where('state', 'open')->take(3)->values()->all()]),
                    ];
                })->all());
            });
            array_push($plans, ...($found ?? []));
        }

        return $plans;
    }

    /** @return array{id: string, name: string, number: int, age: int, birthDate: string, phone: ?string, messages: ?string} */
    private function who(Patient $p): array
    {
        return ['id' => $p->merged_into ?? $p->id, 'name' => $p->name(), 'number' => $p->file_number, 'age' => (int) Carbon::parse($p->birth_date)->age, 'birthDate' => $p->birth_date, 'phone' => $p->phone, 'messages' => $p->messages];
    }
}
