<?php

declare(strict_types=1);

namespace App\Therapy;

use App\Access\Ability;
use App\Booking\BookingSettings;
use App\Booking\CareLink;
use App\Care\CareBook;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Patients\Patient;
use App\Prices\Service;
use App\Specialists\SpecialistBook;
use App\Specialists\SpecialistRules;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Pages of the therapist, and the exercises in the app of the patient. */
final readonly class TherapyReport
{
    public function __construct(private SpecialistRules $rules, private SpecialistBook $book, private TherapyBook $therapy) {}

    /** For the menu: pain at home that nobody looked at. */
    public function waiting(): int
    {
        return TherapyPlan::query()->where('state', 'on')->whereNotNull('alert_at')->count();
    }

    /** @return array<string, mixed> */
    public function board(Centre $centre): array
    {
        $country = Country::of($centre->country);
        $today = $country->today();
        $plans = TherapyPlan::query()->with(['patient' => fn ($q) => $q->withoutGlobalScope('real')])->where('state', 'on')->latest()->limit(300)->get();
        $ids = $plans->pluck('id');
        $booked = $this->book->booked(array_values(array_map(strval(...), $plans->pluck('patient_id')->unique()->all())), $country);
        $held = $this->held()->whereIn('plan_id', $ids)->get()->groupBy('plan_id');
        $ticks = TherapyTick::query()->whereIn('plan_id', $ids)->selectRaw('plan_id, max(day) as day')->groupBy('plan_id')->toBase()->pluck('day', 'plan_id');
        $since = TherapyExercise::query()->whereIn('plan_id', $ids)->whereNull('until_on')->selectRaw('plan_id, min(from_on) as day')->groupBy('plan_id')->toBase()->pluck('day', 'plan_id');
        $quiet = $today->copy()->subDays((int) $this->rules->therapy['quietDays'])->toDateString();
        $rows = [];

        foreach ($plans as $p) {
            $visit = $booked[$p->patient_id] ?? null;
            $lastTick = (string) ($ticks[$p->id] ?? $since[$p->id] ?? '');
            $state = match (true) {
                $p->alert !== null => 'pain', $p->in_app && $lastTick !== '' && $lastTick < $quiet => 'quiet', $visit === null => 'book', default => 'going',
            };
            $rows[] = [
                'id' => $p->id, 'patientId' => $p->patient->merged_into ?? $p->patient_id, 'patient' => $p->patient->name(), 'number' => $p->patient->file_number, 'phone' => $p->patient->phone, 'what' => "{$p->about['goal']}. ".count($held->get($p->id) ?? [])." of {$p->sessions} sessions", 'state' => $state,
                'words' => ['pain' => 'Pain '.($p->alert['pain'] ?? '').' at home', 'quiet' => 'No exercises for a week', 'book' => 'No visit booked', 'going' => 'Goes on'][$state], 'area' => ['pain' => 'support', 'quiet' => 'day', 'book' => 'store', 'going' => 'money'][$state], 'day' => $p->alert['day'] ?? $visit,
            ];
        }

        $rank = ['pain' => 0, 'quiet' => 1, 'book' => 2, 'going' => 3];
        usort($rows, fn (array $a, array $b): int => $rank[$a['state']] <=> $rank[$b['state']]);
        $first = array_key_first(SpecialistBook::months($country)).'-01';
        $sessions = $this->held()->where('day', '>=', $first)->pluck('day')->map(strval(...));
        $ended = TherapyPlan::query()->where('state', 'ended')->where('ended_at', '>=', $first)->get();
        $count = fn (string $s): int => count(array_filter($rows, fn (array $r): bool => $r['state'] === $s));

        return [
            'rows' => $rows, 'numbers' => ['pain' => $count('pain'), 'quiet' => $count('quiet'), 'on' => $plans->count(), 'month' => $sessions->filter(fn (string $d): bool => str_starts_with($d, $today->format('Y-m')))->count()],
            'months' => SpecialistBook::perMonth($sessions, $ended->map(fn (TherapyPlan $p): string => (string) $p->ended_at), $country),
            'kinds' => array_values($plans->countBy(fn (TherapyPlan $p): string => $this->rules->therapy['kinds'][$p->about['kind']])->sortDesc()->map(fn (int $n, string $name): array => ['name' => $name, 'value' => $n])->values()->all()),
        ];
    }

    /** @return array<string, mixed> */
    public function file(TherapyPlan $plan, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $patient = $plan->patient()->withoutGlobalScope('real')->firstOrFail();
        $this->book->read('therapy', $patient, $me);
        $names = StaffMember::query()->pluck('name', 'id');
        $sessions = $plan->sessionsHeld()->get();
        $undone = $sessions->whereNotNull('undoes_id')->keyBy('undoes_id');
        $exercises = $plan->exercises()->get();
        $titles = $exercises->mapWithKeys(fn (TherapyExercise $e): array => [$e->id => $e->about['title']]);
        $today = $country->today();
        $ticks = $this->last($plan->ticks()->where('day', '>', $today->copy()->subDays(28)->toDateString())->get());

        return [
            'id' => $plan->id, 'patient' => $this->book->who($patient), 'kind' => $plan->about['kind'], 'title' => $this->rules->therapy['kinds'][$plan->about['kind']], 'state' => $plan->state, 'about' => $plan->about, 'planned' => $plan->sessions, 'stopAt' => $plan->stop_at, 'inApp' => $plan->in_app, 'agreed' => $plan->agreed,
            'alert' => $plan->alert, 'ended' => (string) $plan->ended, 'may' => $me->may(Ability::GiveTherapy), 'since' => $plan->created_at->copy()->setTimezone($country->timezone)->toDateString(),
            'sessions' => array_values($sessions->whereNull('undoes_id')->map(fn (TherapySession $s): array => ['id' => $s->id, 'day' => $s->day, ...$s->body, 'by' => (string) $names->get($s->made_by), 'gone' => $undone->get($s->id)?->body['words']])->all()),
            'exercises' => array_values($this->therapy->running($plan, $today->toDateString())->map(fn (TherapyExercise $e): array => $this->exercise($e))->all()),
            'home' => $this->home($exercises, $ticks, $today),
            'notes' => array_values($ticks->filter(fn (TherapyTick $t): bool => $t->body['note'] !== '' || $t->body['state'] !== 'done' || ($t->body['pain'] ?? 0) >= $plan->stop_at)->sortByDesc('day')->take(12)->map(fn (TherapyTick $t): array => ['day' => $t->day, 'exercise' => (string) $titles->get($t->exercise_id), ...$t->body])->values()->all()),
            'services' => array_values(Service::query()->where('offered', true)->orderBy('name')->get(['id', 'centre_id', 'name'])->map(fn (Service $s): array => ['id' => $s->id, 'name' => $s->name])->all()),
            'lines' => $this->book->lines('therapy', $patient, $country),
        ];
    }

    /** @return list<array{id: string, title: string, goal: string, state: string}> */
    public function of(Patient $patient): array
    {
        return array_values(TherapyPlan::query()->whereIn('patient_id', CareBook::files($patient))->latest()->get()->map(fn (TherapyPlan $p): array => ['id' => $p->id, 'title' => $this->rules->therapy['kinds'][$p->about['kind']], 'goal' => $p->about['goal'], 'state' => $p->state])->all());
    }

    /** @return list<array<string, mixed>> */
    public function mine(CareLink $link, Patient $patient, Centre $centre, Country $country): array
    {
        $today = $country->today();
        $from = $today->copy()->subDays((int) $this->rules->therapy['lateDays'])->toDateString();

        return array_values(TherapyPlan::query()->whereIn('patient_id', CareBook::files($patient))->where(['state' => 'on', 'in_app' => true])->latest()->get()->map(fn (TherapyPlan $p): array => [
            'id' => $p->id, 'link' => $link->id, 'who' => $link->person->first_name, 'centre' => $centre->name, 'phone' => BookingSettings::current()->phone, 'title' => $this->rules->therapy['kinds'][$p->about['kind']], 'goal' => $p->about['goal'], 'done' => $this->held()->where('plan_id', $p->id)->count(), 'planned' => $p->sessions, 'stopAt' => $p->stop_at, 'stopped' => $p->alert !== null,
            'exercises' => array_values($this->therapy->running($p, $today->toDateString())->map(fn (TherapyExercise $e): array => $this->exercise($e))->all()),
            'ticks' => array_values($this->last($p->ticks()->where('day', '>=', $from)->get())->map(fn (TherapyTick $t): array => ['exercise' => $t->exercise_id, 'day' => $t->day, ...$t->body, 'key' => $t->key, 'at' => $t->at->toIso8601String()])->all()),
        ])->all());
    }

    /** @return Builder<TherapySession> Without the ones that were taken back */
    private function held(): Builder
    {
        return TherapySession::query()->whereNull('undoes_id')->whereNotIn('id', TherapySession::query()->whereNotNull('undoes_id')->select('undoes_id'));
    }

    /**
     * @param  Collection<int, TherapyTick>  $ticks
     * @return Collection<int, TherapyTick> The last tap per exercise and day
     */
    private function last(Collection $ticks): Collection
    {
        return $ticks->keyBy(fn (TherapyTick $t): string => "{$t->exercise_id} {$t->day}")->values();
    }

    /**
     * @param  Collection<int, TherapyExercise>  $exercises
     * @param  Collection<int, TherapyTick>  $ticks
     * @return list<array{day: string, done: int, all: int, pain: ?int}>
     */
    private function home(Collection $exercises, Collection $ticks, Carbon $today): array
    {
        $days = [];

        for ($i = 13; $i >= 0; $i--) {
            $day = $today->copy()->subDays($i);
            $of = $ticks->where('day', $day->toDateString());
            $pains = $of->map(fn (TherapyTick $t): ?int => $t->body['pain'])->filter(fn (?int $p): bool => $p !== null);
            $days[] = ['day' => $day->toDateString(), 'done' => $of->filter(fn (TherapyTick $t): bool => $t->body['state'] !== 'not')->count(), 'all' => $exercises->filter(fn (TherapyExercise $e): bool => $e->isFor($day))->count(), 'pain' => $pains->max()];
        }

        return $days;
    }

    /** @return array{id: string, title: string, how: string, amount: string, days: list<int>, until: ?string} */
    private function exercise(TherapyExercise $e): array
    {
        return ['id' => $e->id, ...$e->about, 'days' => $e->days, 'until' => $e->until_on];
    }
}
