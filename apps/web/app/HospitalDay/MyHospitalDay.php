<?php

declare(strict_types=1);

namespace App\HospitalDay;

use App\Booking\CareLink;
use App\Booking\LinkedFiles;
use App\Centres\Centre;
use App\Country\Country;
use App\Identity\Account;
use App\Look\Looks;
use App\Notes\Note;
use App\Wards\AllergyWords;
use App\Wards\MyStays;
use App\Wards\NewsReport;
use App\Wards\RoundDesk;
use App\Wards\ShiftDesk;
use App\Wards\Stay;
use App\Wards\VisitBook;
use Closure;
use Illuminate\Support\Collection;

/** The day in hospital, on the phone of the patient. Only for yourself and your young children, and only while you are there. */
final readonly class MyHospitalDay
{
    public function __construct(private LinkedFiles $files, private DayDesk $desk, private MealDesk $meals, private DayPages $pages, private VisitBook $visits, private Looks $looks) {}

    /** @return array{rows: list<array<string, mixed>>} */
    public function page(Account $account): array
    {
        $rows = [];

        foreach ($this->links($account) as $link) {
            array_push($rows, ...($this->files->inside($link, fn (Centre $centre): array => $this->desk->on($centre) ? array_map(fn (Stay $s): array => $this->row($s, $centre, $link), $this->stays($link)) : []) ?? []));
        }

        return ['rows' => $rows];
    }

    /** @return ?int Answers and open meals. Null: nobody is in hospital */
    public function now(Account $account): ?int
    {
        $here = 0;
        $open = 0;

        foreach ($this->links($account) as $link) {
            $this->files->inside($link, function (Centre $centre) use ($link, &$here, &$open): void {
                foreach ($this->desk->on($centre) ? $this->stays($link) : [] as $s) {
                    $here++;
                    $open += PatientNeed::query()->where('stay_id', $s->id)->whereNull('done_at')->count();
                }
            });
        }

        return $here === 0 ? null : $open;
    }

    public function need(Account $account, string $link, string $stay, string $kind, ?string $words, string $key): void
    {
        $this->change($account, $link, $stay, fn (Stay $s, string $by) => $this->desk->need($s->id, $kind, $words, $by, $key));
    }

    public function back(Account $account, string $link, string $stay, string $need): void
    {
        $this->change($account, $link, $stay, fn (Stay $s) => $this->desk->back($s->id, $need));
    }

    public function ask(Account $account, string $link, string $stay, string $words, string $key): void
    {
        $this->change($account, $link, $stay, fn (Stay $s, string $by) => $this->desk->ask($s->id, $words, $by, $key));
    }

    public function unask(Account $account, string $link, string $stay, string $question): void
    {
        $this->change($account, $link, $stay, fn (Stay $s) => $this->desk->unask($s->id, $question));
    }

    /** @param  array{day: string, meal: string, dish: ?string, key: string}  $said */
    public function choose(Account $account, string $link, string $stay, array $said): void
    {
        $this->change($account, $link, $stay, fn (Stay $s, string $by, Centre $centre) => $this->meals->choose($s->id, [...$said, 'sure' => false], Country::of($centre->country), null));
    }

    /** @return list<array<string, mixed>> For "download my data". Also of stays that are over */
    public function export(Account $account): array
    {
        $out = [];

        foreach ($this->links($account) as $link) {
            array_push($out, ...($this->files->inside($link, function (Centre $centre) use ($link): array {
                $country = Country::of($centre->country);
                $stays = Stay::query()->where('patient_id', $link->patient_id)->orderBy('asked_at')->orderBy('id')->pluck('id')->all();
                $names = $this->pages->names();
                $dishes = FoodDish::query()->pluck('name', 'id');
                $meals = FoodMeal::query()->pluck('name', 'id');
                $row = ['person' => $link->person->first_name, 'centre' => $this->looks->of($centre)->name(),
                    'questions' => array_merge(...array_map(fn (mixed $id): array => $this->pages->questions((string) $id, $country), $stays)),
                    'needs' => array_values(PatientNeed::query()->whereIn('stay_id', $stays)->orderBy('created_at')->orderBy('id')->get()->map(fn (PatientNeed $n): array => array_diff_key($this->pages->need($n, $names, $country), ['id' => 0, 'minutes' => 0]))->all()),
                    'meals' => array_values(FoodChoice::query()->whereIn('stay_id', $stays)->orderBy('created_at')->orderBy('id')->get()->map(fn (FoodChoice $c): array => ['day' => $c->day, 'meal' => (string) $meals->get($c->meal_id), 'chosen' => $c->dish_id === null ? null : (string) $dishes->get($c->dish_id)])->all()),
                    'told_about_the_day' => array_values(DayLine::query()->whereIn('stay_id', $stays)->orderBy('created_at')->orderBy('id')->get()->map(fn (DayLine $l): array => ['day' => $l->day, 'about' => $l->at, 'words' => $l->words])->all())];

                return $row['questions'] === [] && $row['needs'] === [] && $row['meals'] === [] && $row['told_about_the_day'] === [] ? [] : [$row];
            }) ?? []));
        }

        return $out;
    }

    /** @return array<string, mixed> */
    private function row(Stay $s, Centre $centre, CareLink $link): array
    {
        $country = Country::of($centre->country);
        $names = $this->pages->names();
        $today = $country->today();
        $nurse = ShiftDesk::keeper(ShiftDesk::lines($s->id));
        $note = Note::query()->where(['patient_id' => $s->patient_id, 'about_day' => $today->toDateString()])->whereIn('written_by', RoundDesk::doctors()->pluck('id')->all())->orderByDesc('created_at')->orderByDesc('id')->first();
        $rule = MealDesk::rules([$s->id])->get($s->id);

        return [
            'id' => $s->id, 'link' => $link->id, 'who' => $link->person->first_name, 'self' => $link->person->relation === 'self', 'centre' => $this->looks->of($centre)->name(), 'today' => $today->toDateString(), 'at' => now()->setTimezone($country->timezone)->format('H:i'),
            'lines' => array_values(DayLine::query()->where('stay_id', $s->id)->whereNull('off_at')->whereIn('day', [$today->toDateString(), $today->copy()->addDay()->toDateString()])->orderBy('day')->orderByRaw('at asc nulls last')->orderBy('created_at')->orderBy('id')->get()->map(fn (DayLine $l): array => $this->pages->line($l, $country))->all()),
            'nurse' => $nurse === null ? null : (string) $names->get($nurse), 'doctor' => $note === null ? null : (string) $names->get($note->written_by), 'visits' => $this->visits->of(NewsReport::ward($s), $centre),
            // The words of the ward for the kitchen are not for the phone.
            'eats' => $rule->eats ?? true, 'kind' => $rule?->kind_id === null ? null : FoodKind::query()->whereKey($rule->kind_id)->value('name'), 'allergies' => array_column(AllergyWords::of(Collection::make([$s]), $country)[$s->id] ?? [], 'words'),
            'meals' => $this->pages->meals($s, $country, true),
            'needs' => array_values(PatientNeed::query()->where('stay_id', $s->id)->where(fn ($q) => $q->whereNull('done_at')->orWhere('done_at', '>', now()->subHours(12)))->orderByRaw('done_at is not null')->orderByDesc('created_at')->orderBy('id')->limit(12)->get()->map(fn (PatientNeed $n): array => $this->pages->need($n, $names, $country))->all()),
            'questions' => $this->pages->questions($s->id, $country),
        ];
    }

    /** @param  Closure(Stay, string, Centre): mixed  $work */
    private function change(Account $account, string $linkId, string $stay, Closure $work): void
    {
        $link = CareLink::mine($account, $linkId);
        abort_unless(MyStays::sees($link), 404);
        $this->files->inside($link, function (Centre $centre) use ($link, $stay, $work): bool {
            abort_unless($this->desk->on($centre), 404);
            $work(Stay::query()->where('patient_id', $link->patient_id)->findOrFail($stay), $link->person->relation === 'self' ? $link->person->first_name : "A parent of {$link->person->first_name}", $centre);

            return true;
        }) ?? abort(404);
    }

    /** @return list<Stay> */
    private function stays(CareLink $link): array
    {
        return array_values(Stay::query()->with(['patient' => fn ($q) => $q->withoutGlobalScope('real')])->where(['patient_id' => $link->patient_id, 'state' => 'in'])->orderBy('in_at')->orderBy('id')->get()->all());
    }

    /** @return list<CareLink> */
    private function links(Account $account): array
    {
        return array_values(CareLink::query()->with('person')->whereIn('person_id', $account->people()->select('id'))->oldest()->orderBy('id')->get()->filter(MyStays::sees(...))->all());
    }
}
