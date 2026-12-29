<?php

declare(strict_types=1);

namespace App\HospitalDay;

use App\Access\Ability;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Specialists\SpecialistBook;
use App\Wards\AllergyWords;
use App\Wards\ShiftDesk;
use App\Wards\ShiftPages;
use App\Wards\Stay;
use App\Wards\WardRules;
use App\Wards\WardTask;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** The ward sees what patients need and ask. The kitchen sees who eats what. */
final readonly class DayPages
{
    public function __construct(private DayDesk $desk, private ShiftPages $shift, private WardRules $rules, private SpecialistBook $people) {}

    /** For the menu: open needs of my people, and of people whom nobody looks after. */
    public function waiting(Centre $centre, StaffMember $me): int
    {
        return $me->may(Ability::CareForDay) && $this->desk->on($centre) ? PatientNeed::query()->whereNull('done_at')->whereNull('coming_at')->whereIn('stay_id', Stay::query()->where('state', 'in')->select('id'))->get(['id', 'stay_id'])
            ->filter(fn (PatientNeed $n): bool => in_array(ShiftDesk::keeper(ShiftDesk::lines($n->stay_id)), [$me->id, null], true))->count() : 0;
    }

    /** @return array<string, mixed> */
    public function board(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $names = $this->names();
        ['stays' => $here, 'elsewhere' => $elsewhere] = $this->shift->here($centre, $me);
        $ids = array_values($here->pluck('stay.id')->all());
        $needs = PatientNeed::query()->whereIn('stay_id', $ids)->where(fn ($q) => $q->whereNull('done_at')->orWhere('done_at', '>', now()->subHours(12)))->orderBy('created_at')->orderBy('id')->get();
        $questions = RoundQuestion::query()->whereIn('stay_id', $ids)->whereNull('answered_at')->whereNull('off_at')->get(['id', 'stay_id'])->countBy('stay_id');
        $next = $this->next($country);
        $choices = $next === null ? new Collection : MealDesk::choices($ids, [$next['day']]);
        $rules = MealDesk::rules($ids);

        return [
            'at' => now()->setTimezone($country->timezone)->format('H:i'), 'me' => $me->id, 'elsewhere' => $elsewhere, 'next' => $next, 'menu' => FoodDish::query()->where('active', true)->exists(),
            'people' => array_values($here->map(function (array $s) use ($names, $questions, $next, $choices, $rules): array {
                $id = $s['stay']->id;
                $nurse = ShiftDesk::keeper(ShiftDesk::lines($id));
                $eats = $rules->get($id)->eats ?? true;

                return ['id' => $id, 'name' => $s['stay']->patient->name(), 'place' => $s['place'], 'ward' => $s['ward'], 'nurse' => $nurse === null ? null : ['id' => $nurse, 'name' => (string) $names->get($nurse)], 'questions' => (int) ($questions[$id] ?? 0), 'eats' => $eats,
                    'chosen' => $next === null || ! $eats || $choices->has("{$id}/{$next['day']}/{$next['id']}")];
            })->all()),
            'needs' => array_values($needs->map(fn (PatientNeed $n): array => ['stay' => $n->stay_id, ...$this->need($n, $names, $country)])->all()),
            'middle' => $this->middle($ids), 'chart' => $this->hours($needs, $country), 'can' => ['round' => $me->may(Ability::RoundWards), 'menu' => $me->may(Ability::SetMeals)],
        ];
    }

    /** @return array<string, mixed> One patient, seen by the ward */
    public function stay(string $id, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $names = $this->names();
        $stay = Stay::query()->with(['patient' => fn ($q) => $q->withoutGlobalScope('real')])->findOrFail($id);
        $this->people->read('day', $stay->patient, $me);
        $today = $country->today();
        $days = [$today->toDateString(), $today->copy()->addDay()->toDateString()];
        $lines = DayLine::query()->where('stay_id', $id)->whereIn('day', $days)->orderBy('day')->orderByRaw('at asc nulls last')->orderBy('created_at')->orderBy('id')->get();
        $tasks = WardTask::query()->where(['stay_id' => $id, 'kind' => 'task'])->whereNull('done_at')->whereNull('off_at')->whereNotIn('id', $lines->whereNull('off_at')->pluck('task_id')->filter()->all())->orderByRaw('due_at asc nulls last')->orderBy('id')->limit(30)->get();
        $rule = MealDesk::rules([$id])->get($id);

        return [
            'id' => $id, 'open' => $stay->state === 'in', 'patient' => $this->people->who($stay->patient), 'place' => $this->shift->here($centre, $me)['stays']->first(fn (array $s): bool => $s['stay']->id === $id)['place'] ?? null, 'days' => $days, 'me' => $me->id,
            'lines' => array_values($lines->map(fn (DayLine $l): array => [...$this->line($l, $country), 'by' => (string) $names->get($l->made_by), 'off' => $l->off_at !== null])->all()),
            'tasks' => array_values($tasks->map(fn (WardTask $t): array => ['id' => $t->id, 'words' => $t->words, 'at' => $t->due_at === null ? null : $this->time($t->due_at, $country)])->all()),
            'rule' => $rule === null ? null : ['eats' => $rule->eats, 'kind' => $rule->kind_id, 'words' => $rule->words, 'by' => (string) $names->get($rule->made_by), 'at' => $this->time($rule->created_at, $country)],
            'kinds' => $this->kinds(), 'allergies' => AllergyWords::of(Collection::make([$stay]), $country)[$id] ?? [], 'meals' => $this->meals($stay, $country, false),
            'needs' => array_values(PatientNeed::query()->where('stay_id', $id)->where(fn ($q) => $q->whereNull('done_at')->orWhere('done_at', '>', now()->subDay()))->orderByRaw('done_at is not null')->orderByDesc('created_at')->orderBy('id')->limit(40)->get()->map(fn (PatientNeed $n): array => $this->need($n, $names, $country))->all()),
            'questions' => $this->questions($id, $country), 'can' => ['round' => $me->may(Ability::RoundWards)],
        ];
    }

    /** @return array<string, mixed> One list for one meal. Names and birth dates, because a tray must find the right person */
    public function kitchen(Centre $centre, StaffMember $me, ?string $day, ?string $meal): array
    {
        $country = Country::of($centre->country);
        $today = $country->today();
        $days = [$today->toDateString(), $today->copy()->addDay()->toDateString()];
        $next = $this->next($country);
        $day = in_array($day, $days, true) ? $day : ($next['day'] ?? $days[0]);
        $meals = FoodMeal::query()->where('active', true)->orderBy('at')->orderBy('id')->get();
        $of = $meals->firstWhere('id', $meal) ?? $meals->firstWhere('id', $next['id'] ?? null) ?? $meals->first();
        // Whoever cooks sees every ward. Whoever nurses sees the own ones.
        $here = $this->shift->here($centre, $me, ! $me->may(Ability::NurseWards))['stays'];
        $ids = array_values($here->pluck('stay.id')->all());
        $allergies = AllergyWords::of($here->pluck('stay'), $country);
        [$rules, $choices] = [MealDesk::rules($ids), MealDesk::choices($ids, [$day])];
        $dishes = FoodDish::query()->get()->keyBy('id');
        $kinds = FoodKind::query()->pluck('name', 'id');
        $ends = $of === null ? null : MealDesk::ends($of, $day, $country);
        $rows = $of === null ? new Collection : $here->map(function (array $s) use ($of, $day, $rules, $choices, $dishes, $kinds, $allergies, $ends): array {
            $id = $s['stay']->id;
            [$rule, $choice] = [$rules->get($id), $choices->get("{$id}/{$day}/{$of->id}")];
            $dish = $choice?->dish_id === null ? null : $dishes->get($choice->dish_id);
            $state = match (true) {
                $rule !== null && ! $rule->eats => 'nothing', $choice === null => 'open', $dish === null => 'no', ! MealDesk::fits($dish, $rule) || ! MealDesk::offered($dish, $of, $day) => 'unfit', default => 'dish'
            };

            return ['id' => $id, 'name' => $s['stay']->patient->name(), 'born' => $s['stay']->patient->birth_date, 'ward' => $s['ward'], 'place' => $s['place'], 'state' => $state, 'dish' => $dish?->name, 'kind' => $rule?->kind_id === null ? null : (string) $kinds->get($rule->kind_id), 'words' => $rule?->words,
                'allergies' => $allergies[$id] ?? [], 'same' => $dish === null || $state !== 'dish' ? [] : MealDesk::same($dish, $allergies[$id] ?? []),
                // The kitchen may have begun with the old one.
                'late' => $ends->isPast() && (($rule !== null && $rule->created_at->gt($ends)) || ($choice !== null && $choice->created_at->gt($ends)))];
        })->values();

        return [
            'at' => $this->time(now(), $country), 'days' => $days, 'day' => $day, 'meal' => $of?->id, 'ends' => $ends === null ? null : $this->time($ends, $country), 'over' => $ends?->isPast() ?? false,
            'meals' => array_values($meals->map(fn (FoodMeal $m): array => ['id' => $m->id, 'name' => $m->name, 'at' => $m->at])->all()), 'rows' => array_values($rows->all()), 'can' => ['menu' => $me->may(Ability::SetMeals)],
        ];
    }

    /** @return array<string, mixed> */
    public function menu(): array
    {
        return [
            'kinds' => $this->kinds(),
            'meals' => array_values(FoodMeal::query()->where('active', true)->orderBy('at')->orderBy('id')->get()->map(fn (FoodMeal $m): array => ['id' => $m->id, 'name' => $m->name, 'at' => $m->at, 'until' => $m->until, 'before' => $m->day_before])->all()),
            'dishes' => array_values(FoodDish::query()->where('active', true)->orderBy('name')->orderBy('id')->get()->map(fn (FoodDish $d): array => ['id' => $d->id, 'name' => $d->name, 'words' => $d->words, 'meals' => $d->meals, 'kinds' => $d->kinds, 'days' => $d->days])->all()),
        ];
    }

    /**
     * Today and tomorrow, with what can be chosen.
     *
     * @param  bool  $mine  Seen by the patient
     * @return list<array<string, mixed>>
     */
    public function meals(Stay $stay, Country $country, bool $mine): array
    {
        $today = $country->today();
        $days = [$today->toDateString(), $today->copy()->addDay()->toDateString()];
        $dishes = FoodDish::query()->orderBy('name')->orderBy('id')->get();
        $allergies = AllergyWords::of(Collection::make([$stay]), $country)[$stay->id] ?? [];
        $rule = MealDesk::rules([$stay->id])->get($stay->id);
        $choices = MealDesk::choices([$stay->id], $days);
        $out = [];

        foreach ($days as $day) {
            foreach (FoodMeal::query()->where('active', true)->orderBy('at')->orderBy('id')->get() as $m) {
                $ends = MealDesk::ends($m, $day, $country);
                $choice = $choices->get("{$stay->id}/{$day}/{$m->id}");
                $of = $choice?->dish_id === null ? null : $dishes->firstWhere('id', $choice->dish_id);
                $over = now()->gte((Carbon::createFromFormat('Y-m-d H:i', "{$day} {$m->at}", $country->timezone) ?? now())->addHour());

                if ($over) {
                    continue;
                }

                $out[] = ['meal' => $m->id, 'name' => $m->name, 'day' => $day, 'at' => $m->at, 'ends' => $this->time($ends, $country), 'open' => $mine ? $ends->isFuture() : true,
                    'choice' => $choice === null ? null : ['dish' => $of?->id, 'name' => $of?->name, 'mine' => $choice->made_by === null, 'fits' => $of === null || (MealDesk::fits($of, $rule) && MealDesk::offered($of, $m, $day))],
                    'dishes' => array_values($dishes->filter(fn (FoodDish $d): bool => MealDesk::offered($d, $m, $day) && MealDesk::fits($d, $rule))->map(fn (FoodDish $d): array => ['id' => $d->id, 'name' => $d->name, 'words' => $d->words, 'same' => MealDesk::same($d, $allergies)])->all())];
            }
        }

        return $out;
    }

    /** @return array{id: string, words: string, day: string, at: ?string, state: 'done'|'late'|'next'} */
    public function line(DayLine $l, Country $country): array
    {
        $done = $l->done_at !== null || ($l->task_id !== null && WardTask::query()->whereKey($l->task_id)->whereNotNull('done_at')->exists());
        $late = ! $done && $l->at !== null && now()->gt((Carbon::createFromFormat('Y-m-d H:i', "{$l->day} {$l->at}", $country->timezone) ?? now())->addMinutes($this->rules->day['lateMinutes']));

        return ['id' => $l->id, 'words' => $l->words, 'day' => $l->day, 'at' => $l->at, 'state' => $done ? 'done' : ($late ? 'late' : 'next')];
    }

    /** @return list<array<string, mixed>> */
    public function questions(string $stay, Country $country): array
    {
        $names = $this->names();

        return array_values(RoundQuestion::query()->where('stay_id', $stay)->whereNull('off_at')->orderByRaw('answered_at is not null')->orderByRaw('answered_at desc')->orderBy('created_at')->orderBy('id')->limit(40)->get()->map(fn (RoundQuestion $q): array => [
            'id' => $q->id, 'words' => $q->words, 'by' => $q->by, 'at' => $this->time($q->created_at, $country), 'answer' => $q->answered_at === null ? null : ['words' => $q->answer, 'by' => (string) $names->get((string) $q->answered_by), 'at' => $this->time($q->answered_at, $country)],
        ])->all());
    }

    /**
     * @param  Collection<array-key, string>  $names
     * @return array<string, mixed>
     */
    public function need(PatientNeed $n, Collection $names, Country $country): array
    {
        $step = fn (?Carbon $at, ?string $by): ?array => $at === null ? null : ['at' => $this->time($at, $country), 'by' => $by === null ? null : (string) $names->get($by)];

        return ['id' => $n->id, 'kind' => $n->kind, 'words' => $n->words, 'by' => $n->by, 'at' => $this->time($n->created_at, $country), 'minutes' => (int) $n->created_at->diffInMinutes(now()), 'coming' => $step($n->coming_at, $n->coming_by), 'done' => $step($n->done_at, $n->done_by)];
    }

    /** @return Collection<array-key, string> */
    public function names(): Collection
    {
        return StaffMember::query()->orderBy('id')->get()->toBase()->pluck('name', 'id');
    }

    /** @return ?array{id: string, name: string, day: string, at: string} The next meal that comes */
    private function next(Country $country): ?array
    {
        $now = now()->setTimezone($country->timezone);
        $meals = FoodMeal::query()->where('active', true)->orderBy('at')->orderBy('id')->get();
        $today = $meals->first(fn (FoodMeal $m): bool => $m->at > $now->format('H:i'));
        $of = $today ?? $meals->first();

        return $of === null ? null : ['id' => $of->id, 'name' => $of->name, 'day' => ($today === null ? $now->addDay() : $now)->toDateString(), 'at' => $of->at];
    }

    /** @return list<array{id: string, name: string}> */
    private function kinds(): array
    {
        return array_values(FoodKind::query()->where('active', true)->orderBy('name')->orderBy('id')->get()->map(fn (FoodKind $k): array => ['id' => $k->id, 'name' => $k->name])->all());
    }

    /**
     * @param  list<string>  $stays
     * @return ?int Minutes until somebody said "I come" or did it. Half of them were faster. The last 7 days
     */
    private function middle(array $stays): ?int
    {
        $all = PatientNeed::query()->whereIn('stay_id', $stays)->where('created_at', '>', now()->subDays(7))->where(fn ($q) => $q->whereNotNull('coming_at')->orWhereNotNull('done_by'))->get(['id', 'created_at', 'coming_at', 'done_at'])->map(fn (PatientNeed $n): float => $n->created_at->diffInMinutes($n->coming_at ?? $n->done_at ?? now()))->sort()->values();

        return $all->isEmpty() ? null : (int) round((float) $all[intdiv($all->count() - 1, 2)]);
    }

    /**
     * @param  Collection<int, PatientNeed>  $needs
     * @return array{labels: list<string>, asked: list<int>}
     */
    private function hours(Collection $needs, Country $country): array
    {
        $first = now()->setTimezone($country->timezone)->startOfHour()->subHours(11);
        $hours = array_map(fn (int $i): Carbon => $first->copy()->addHours($i), range(0, 11));

        return ['labels' => array_map(fn (Carbon $h): string => $h->format('H:i'), $hours), 'asked' => array_map(fn (Carbon $h): int => $needs->filter(fn (PatientNeed $n): bool => $n->created_at->gte($h) && $n->created_at->lt($h->copy()->addHour()))->count(), $hours)];
    }

    private function time(Carbon $at, Country $country): string
    {
        return $at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i');
    }
}
