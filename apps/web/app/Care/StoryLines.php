<?php

declare(strict_types=1);

namespace App\Care;

use App\Centres\Centre;
use App\Country\Country;
use Illuminate\Support\Carbon;

/**
 * Lines of a story in one shape: for the patient, for a doctor with a yes, and for the own care team. Runs inside the centre.
 *
 * @phpstan-type Entry array{id: string, kind: string, at: string, title: string, text: ?string, values: ?object, items: list<array{name: string, count: int, batch: string}>, by: ?string, centre: ?string, corrected: bool, visit: ?array{link: string, id: string}, ended: ?string, parts?: list<array{key: string, title: string, text: string}>, note?: array<string, mixed>, helped?: bool, points?: object}
 */
final readonly class StoryLines
{
    /**
     * Values and treatments as they count now. A line that was taken out may be about somebody else, so it is not here.
     *
     * @param  list<string>  $files
     * @return list<Entry>
     */
    public function care(array $files, Centre $centre, string $name, int $most, bool $signs = false): array
    {
        $sets = VitalSigns::query()->with('person')->whereIn('patient_id', $files)->orderByDesc('taken_at')->limit($most)->get();
        $replaced = $sets->pluck('corrects_id')->filter()->flip();
        $treatments = Treatment::query()->with('person')->whereIn('patient_id', $files)->latest()->limit($most)->get();
        $undone = $treatments->pluck('undoes_id')->filter()->flip();

        return [
            ...array_values($sets->toBase()->filter(fn (VitalSigns $v): bool => $v->values !== [] && ! $replaced->has($v->id))
                ->map(fn (VitalSigns $v): array => [...$this->entry($v->id, 'vitals', $this->here($v->taken_at, $centre), 'Measured', values: (object) $v->values, by: $v->person->name, centre: $name, corrected: $v->corrects_id !== null), ...($signs ? ['points' => (object) ($v->signals['points'] ?? [])] : [])])->all()),
            ...array_values($treatments->toBase()->filter(fn (Treatment $t): bool => $t->undoes_id === null && ! $undone->has($t->id))
                ->map(fn (Treatment $t): array => $this->entry($t->id, 'treatment', $this->here($t->created_at, $centre), $t->what, items: $t->items, by: $t->person->name, centre: $name))->all()),
        ];
    }

    /**
     * @param  list<array{name: string, count: int, batch: string}>  $items
     * @param  ?array{link: string, id: string}  $visit
     * @return Entry
     */
    public function entry(string $id, string $kind, string $at, string $title, ?string $text = null, ?object $values = null, array $items = [], ?string $by = null, ?string $centre = null, bool $corrected = false, ?array $visit = null, ?string $ended = null): array
    {
        return ['id' => $id, 'kind' => $kind, 'at' => $at, 'title' => $title, 'text' => $text ?: null, 'values' => $values, 'items' => $items, 'by' => $by, 'centre' => $centre, 'corrected' => $corrected, 'visit' => $visit, 'ended' => $ended];
    }

    public function here(Carbon $at, Centre $centre): string
    {
        return $at->copy()->setTimezone(Country::of($centre->country)->timezone)->format('Y-m-d H:i');
    }
}
