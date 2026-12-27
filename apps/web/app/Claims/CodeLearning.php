<?php

declare(strict_types=1);

namespace App\Claims;

use App\Access\Ability;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** What helps with codes and what does not. A doctor sees the own numbers, the owner sees each doctor, a practice manager only the sum. */
final readonly class CodeLearning
{
    public function __construct(private CodeWords $words, private CodeBook $book) {}

    /** @return array<string, mixed> */
    public function page(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $all = $me->may(Ability::SeeCodeNumbers);
        $from = now()->subDays($this->words->number('days'));
        $choices = CodeChoice::query()->toBase()->when(! $all, fn ($q) => $q->where('person_id', $me->id))->where('created_at', '>=', $from)->get(['person_id', 'kind', 'offered', 'taken', 'own', 'refused', 'why', 'created_at']);
        $returns = CodeReturn::query()->toBase()->when(! $all, fn ($q) => $q->where('person_id', $me->id))->where('created_at', '>=', $from)->get(['person_id', 'source']);
        $count = [];

        foreach ($choices as $c) {
            foreach ((array) json_decode((string) $c->refused, true) as $why => $many) {
                $count[$why] = ($count[$why] ?? 0) + (int) $many;
            }
        }

        $examples = CodeExample::query()->whereNull('stopped_at')->latest()->limit($this->words->number('examplesMost'))->get();
        $names = StaffMember::query()->get()->keyBy('id');

        return [
            'all' => $all, 'numbers' => $this->sum($choices, $returns), 'weeks' => $this->weeks($choices, $country), 'hasList' => $this->book->now() !== null,
            'refused' => $this->rows($count), 'changed' => $this->rows($choices->whereNotNull('why')->countBy(fn (object $c): string => (string) $c->why)->all()),
            'people' => $me->isOwner() ? array_values($choices->groupBy('person_id')->map(fn (Collection $g, string $id): array => ['id' => $id, 'name' => (string) $names->get($id)?->name, ...$this->sum($g, $returns->where('person_id', $id))])->sortByDesc('confirmed')->values()->all()) : null,
            'examples' => array_values($examples->map(fn (CodeExample $e): array => ['id' => $e->id, 'words' => $e->words, 'codes' => $e->codes, 'why' => $e->why, 'by' => (string) $names->get($e->made_by)?->name, 'at' => $e->created_at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i')])->all()),
            'may' => ['teach' => $me->may(Ability::TeachCodes)],
        ];
    }

    /**
     * @param  Collection<int, \stdClass>  $choices
     * @param  Collection<int, \stdClass>  $returns
     * @return array{confirmed: int, helped: int, taken: int, changed: int, asked: int, back: int}
     */
    private function sum(Collection $choices, Collection $returns): array
    {
        $first = $choices->where('kind', 'first');

        return [
            'confirmed' => $first->count(), 'helped' => $first->where('offered', '>', 0)->count(), 'taken' => $first->where('taken', '>', 0)->count(),
            'changed' => $choices->where('kind', '<>', 'first')->count(), 'asked' => $returns->where('source', 'asked')->count(), 'back' => $returns->where('source', 'back')->count(),
        ];
    }

    /**
     * @param  Collection<int, \stdClass>  $choices
     * @return array{labels: list<string>, taken: list<int>, other: list<int>, none: list<int>}
     */
    private function weeks(Collection $choices, Country $country): array
    {
        $many = $this->words->number('weeks');
        $start = Carbon::now($country->timezone)->startOfWeek()->subWeeks($many - 1);
        $weeks = array_map(fn (int $i): string => $start->copy()->addWeeks($i)->toDateString(), range(0, $many - 1));
        $by = $choices->where('kind', 'first')->groupBy(fn (object $c): string => Carbon::parse((string) $c->created_at)->setTimezone($country->timezone)->startOfWeek()->toDateString());
        $of = fn (callable $is): array => array_map(fn (string $w): int => ($by->get($w) ?? collect())->filter($is)->count(), $weeks);

        return ['labels' => array_map(fn (string $w): string => Carbon::parse($w)->format('j M'), $weeks), 'taken' => $of(fn (\stdClass $c): bool => $c->taken > 0), 'other' => $of(fn (\stdClass $c): bool => $c->taken === 0 && $c->offered > 0), 'none' => $of(fn (\stdClass $c): bool => $c->offered === 0)];
    }

    /**
     * @param  array<array-key, int>  $count
     * @return list<array{key: string, many: int}>
     */
    private function rows(array $count): array
    {
        arsort($count);

        return array_map(fn (int|string $k): array => ['key' => (string) $k, 'many' => $count[$k]], array_keys($count));
    }
}
