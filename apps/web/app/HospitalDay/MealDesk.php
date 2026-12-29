<?php

declare(strict_types=1);

namespace App\HospitalDay;

use App\Activity\ActivityLog;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Patients\Patient;
use App\Refusal;
use App\Wards\AllergyWords;
use App\Wards\Stay;
use App\Wards\WardBook;
use App\Wards\WardRules;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/** The menu of the hospital, what somebody may eat, and what somebody has chosen. No menu, no kind of food and no hour comes from us. */
final readonly class MealDesk
{
    public function __construct(private DayDesk $day, private WardBook $book, private ActivityLog $log, private WardRules $rules) {}

    public function kind(?string $id, string $name, bool $active, StaffMember $me): void
    {
        $this->save(FoodKind::class, $id, ['name' => $name, 'active' => $active], $this->rules->day['mostKinds'], $me);
    }

    /** @param  array{name: string, at: string, until: string, day_before: bool, active: bool}  $said */
    public function meal(?string $id, array $said, StaffMember $me): void
    {
        $said['day_before'] || $said['until'] <= $said['at'] || throw ValidationException::withMessages(['until' => 'The choice has to end before the meal comes.']);
        $this->save(FoodMeal::class, $id, $said, $this->rules->day['mostMeals'], $me);
    }

    /** @param  array{name: string, words: string, meals: list<string>, kinds: list<string>, days: list<int>, active: bool}  $said */
    public function dish(?string $id, array $said, StaffMember $me): void
    {
        $this->book->alone(function () use (&$said): void {
            $said['meals'] = array_values(FoodMeal::query()->whereIn('id', $said['meals'])->orderBy('at')->orderBy('id')->pluck('id')->all());
            $said['kinds'] = array_values(FoodKind::query()->whereIn('id', $said['kinds'])->orderBy('name')->orderBy('id')->pluck('id')->all());
            $said['meals'] !== [] || throw ValidationException::withMessages(['meals' => 'Choose at least one meal.']);
        });
        $this->save(FoodDish::class, $id, $said, $this->rules->day['mostDishes'], $me);
    }

    /** @param  array{eats: bool, kind: ?string, words: ?string, key: string}  $said */
    public function rule(string $stay, array $said, StaffMember $me): void
    {
        $this->day->alone($stay, function (Stay $s) use ($said, $me): void {
            if (FoodRule::query()->where('key', $said['key'])->exists()) {
                return;
            }

            $said['kind'] === null || FoodKind::query()->where('active', true)->whereKey($said['kind'])->exists() || throw ValidationException::withMessages(['kind' => 'Choose a kind of food.']);
            FoodRule::create(['stay_id' => $s->id, 'patient_id' => $s->patient_id, 'eats' => $said['eats'], 'kind_id' => $said['kind'], 'words' => $said['words'], 'made_by' => $me->id, 'key' => $said['key']]);
            $this->log->centre($me, $said['eats'] ? 'day.food' : 'day.nothing', ['person' => Patient::query()->withoutGlobalScope('real')->findOrFail($s->patient_id)->name()], patientId: $s->patient_id);
        });
    }

    /**
     * @param  array{day: string, meal: string, dish: ?string, sure: bool, key: string}  $said
     * @param  ?StaffMember  $me  Null: the patient
     */
    public function choose(string $stay, array $said, Country $country, ?StaffMember $me): void
    {
        $this->day->alone($stay, function (Stay $s) use ($said, $country, $me): void {
            if (FoodChoice::query()->where('key', $said['key'])->exists()) {
                return;
            }

            $today = $country->today();
            in_array($said['day'], [$today->toDateString(), $today->copy()->addDay()->toDateString()], true) || throw new Refusal('Choose for today or tomorrow.');
            $meal = FoodMeal::query()->where('active', true)->findOrFail($said['meal']);
            $rule = self::rules([$s->id])->get($s->id);
            $rule === null || $rule->eats || throw new Refusal($me === null ? 'You may not eat or drink right now. Ask your nurse.' : 'This person may not eat or drink now. Change that first.');
            $me !== null || self::ends($meal, $said['day'], $country)->isFuture() || throw new Refusal('The kitchen has begun already. Ask your nurse.');
            $me === null || $this->comes($meal, $said['day'], $country)->isFuture() || throw new Refusal('This meal is over.');

            if ($said['dish'] !== null) {
                $dish = FoodDish::query()->findOrFail($said['dish']);
                self::offered($dish, $meal, $said['day']) && self::fits($dish, $rule) || throw new Refusal('This is not on the menu for this meal. Load the page again.');
                $same = self::same($dish, AllergyWords::of(Collection::make([$s]), $country)[$s->id] ?? []);
                // The same word can be harmless, and a missing word can be dangerous. So a person looks.
                $same === [] || ($me !== null && $said['sure']) || throw ($me === null ? new Refusal('A word of your allergies stands in this dish: '.implode(', ', $same).'. Ask your nurse.') : ValidationException::withMessages(['sure' => 'The same word stands in the allergies: '.implode(', ', $same).'. Look once more, then tick the box.']));
            }

            FoodChoice::create(['stay_id' => $s->id, 'patient_id' => $s->patient_id, 'day' => $said['day'], 'meal_id' => $meal->id, 'dish_id' => $said['dish'], 'made_by' => $me?->id, 'key' => $said['key']]);
        });
    }

    /**
     * @param  array<array-key, string>  $stays
     * @return Collection<string, FoodRule> The newest one of each stay
     */
    public static function rules(array $stays): Collection
    {
        return FoodRule::query()->whereIn('stay_id', $stays)->orderBy('created_at')->orderBy('id')->get()->toBase()->keyBy('stay_id');
    }

    /**
     * @param  array<array-key, string>  $stays
     * @param  list<string>  $days
     * @return Collection<string, FoodChoice> The newest one, by "stay/day/meal"
     */
    public static function choices(array $stays, array $days): Collection
    {
        return FoodChoice::query()->whereIn('stay_id', $stays)->whereIn('day', $days)->orderBy('created_at')->orderBy('id')->get()->toBase()->keyBy(fn (FoodChoice $c): string => "{$c->stay_id}/{$c->day}/{$c->meal_id}");
    }

    /** Until when a patient can choose. */
    public static function ends(FoodMeal $m, string $day, Country $country): Carbon
    {
        $at = Carbon::createFromFormat('Y-m-d H:i', "{$day} {$m->until}", $country->timezone) ?? now();

        return $m->day_before ? $at->subDay() : $at;
    }

    public static function offered(FoodDish $d, FoodMeal $m, string $day): bool
    {
        return $d->active && in_array($m->id, $d->meals, true) && ($d->days === [] || in_array(Carbon::parse($day)->dayOfWeekIso, $d->days, true));
    }

    public static function fits(FoodDish $d, ?FoodRule $rule): bool
    {
        return $rule?->kind_id === null || in_array($rule->kind_id, $d->kinds, true);
    }

    /**
     * Words that stand in the dish and in an allergy. It finds the same word, and nothing more: "none found" never means "safe".
     *
     * @param  list<array{words: string, from: string, day: string}>  $allergies
     * @return list<string>
     */
    public static function same(FoodDish $d, array $allergies): array
    {
        // "Eggs" and "egg" are the same word here.
        $words = fn (string $s): array => array_map(fn (string $w): string => rtrim($w, 's'), array_filter(preg_split('/[^\p{L}]+/u', mb_strtolower($s)) ?: [], fn (string $w): bool => mb_strlen($w) >= 3 && ! in_array($w, ['and', 'the', 'with', 'from', 'not', 'for', 'all', 'has', 'allergic', 'allergy', 'none', 'very', 'gets', 'food'], true)));

        return array_values(array_unique(array_intersect($words("{$d->name} {$d->words}"), $words(implode(' ', array_column($allergies, 'words'))))));
    }

    private function comes(FoodMeal $m, string $day, Country $country): Carbon
    {
        return (Carbon::createFromFormat('Y-m-d H:i', "{$day} {$m->at}", $country->timezone) ?? now())->addHour();
    }

    /**
     * @param  class-string<FoodKind>|class-string<FoodMeal>|class-string<FoodDish>  $of
     * @param  array<string, mixed>  $said
     */
    private function save(string $of, ?string $id, array $said, int $most, StaffMember $me): void
    {
        $this->book->alone(function () use ($of, $id, $said, $most, $me): void {
            $of::query()->where('active', true)->whereRaw('lower(name) = lower(?)', [$said['name']])->when($id !== null, fn ($q) => $q->where('id', '<>', $id))->exists() && throw ValidationException::withMessages(['name' => 'This name stands there already.']);
            $id !== null || $of::query()->where('active', true)->count() < $most || throw new Refusal("At most {$most} here. Take something away first.");
            $id === null ? $of::query()->create([...$said, 'made_by' => $me->id]) : $of::query()->findOrFail($id)->update([...$said, 'made_by' => $me->id]);
            $this->log->centre($me, 'day.menu', ['what' => (string) $said['name']]);
        });
    }
}
