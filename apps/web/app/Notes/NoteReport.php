<?php

declare(strict_types=1);

namespace App\Notes;

use App\Care\CareBook;
use App\Care\StoryLines;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\NoteHelp\SecondSignature;
use App\Patients\Patient;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Notes in the shape of the story: one view for the care team, one for the patient. Runs inside the centre.
 *
 * @phpstan-import-type Entry from StoryLines
 */
final readonly class NoteReport
{
    private const int MOST = 100;

    public function __construct(private NoteRules $rules, private StoryLines $lines, private SecondSignature $second) {}

    /** @return list<Entry> */
    public function forTeam(Patient $patient, Centre $centre, string $name, StaffMember $me): array
    {
        [$notes, $newest, $open] = $this->notes(CareBook::files($patient));
        $checks = $this->second->of(array_values(array_map(strval(...), $notes->keys()->all())), $me, fn (Carbon $at): string => $this->lines->here($at, $centre));

        return array_values($newest->map(function (Note $n) use ($notes, $open, $centre, $name, $me, $checks): array {
            $reads = $n->isReadableBy($me);
            $older = [];

            for ($old = $notes->get($n->corrects_id ?? ''), $why = $n->why; $reads && $old !== null; $why = $old->why, $old = $notes->get($old->corrects_id ?? '')) {
                $older[] = ['id' => $old->id, 'at' => $this->lines->here($old->created_at, $centre), 'why' => $why, 'parts' => $this->rules->parts($old->body)];
            }

            return [
                ...$this->line($n, $notes, $centre, $name, $reads ? $this->rules->parts($n->body) : []),
                'note' => ['mine' => $n->written_by === $me->id, 'closed' => $n->closed, 'locked' => ! $reads, 'open' => $open[$n->id] ?? false, 'late' => $reads ? $n->late : null, 'signed' => $this->lines->here($n->created_at, $centre), 'older' => $older, 'check' => $reads ? ($checks[$n->id] ?? null) : null],
            ];
        })->all());
    }

    /**
     * What the writer lets the patient read: the part for the patient, or the whole note.
     *
     * @param  list<string>  $files
     * @return list<Entry>
     */
    public function forPatient(array $files, Centre $centre, string $name): array
    {
        [$notes, $newest, $open] = $this->notes($files);

        return array_values($newest->map(function (Note $n) use ($notes, $open, $centre, $name): array {
            $all = ! $n->closed && ($open[$n->id] ?? false);

            return $this->line($n, $notes, $centre, $name, $this->rules->parts($all ? $n->body : array_intersect_key($n->body, [NoteRules::ADVICE => ''])));
        })->filter(fn (array $e): bool => ($e['parts'] ?? []) !== [])->all());
    }

    /**
     * @param  list<string>  $files
     * @return array{Collection<string, Note>, Collection<string, Note>, array<string, bool>} All, the ones that count now, and what the patient may read
     */
    private function notes(array $files): array
    {
        $notes = Note::query()->with('person')->whereIn('patient_id', $files)->orderByDesc('about_day')->orderByDesc('created_at')->limit(self::MOST)->get()->toBase()->keyBy('id');
        $newest = $notes->except($notes->pluck('corrects_id')->filter()->all());

        return [$notes, $newest, NoteOpening::of(array_values(array_map(strval(...), $newest->keys()->all())))];
    }

    /**
     * @param  Collection<string, Note>  $notes
     * @param  list<array{key: string, title: string, text: string}>  $parts
     * @return Entry
     */
    private function line(Note $n, Collection $notes, Centre $centre, string $name, array $parts): array
    {
        for ($first = $n; $notes->has($first->corrects_id ?? ''); $first = $notes[$first->corrects_id]);
        // Written later: it stands at the day of care, without a time that nobody knows.
        $at = $n->late === null ? $this->lines->here($first->created_at, $centre) : $n->about_day;

        return [...$this->lines->entry($n->id, 'note', $at, 'Note', by: $n->person->name, centre: $name, corrected: $n->corrects_id !== null), 'parts' => $parts, 'helped' => $n->helped];
    }
}
