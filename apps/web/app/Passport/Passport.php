<?php

declare(strict_types=1);

namespace App\Passport;

use App\Booking\CareLink;
use App\Booking\LinkedFiles;
use App\Booking\VisitForm;
use App\Care\CareBook;
use App\Care\StoryLines;
use App\Centres\Centre;
use App\Diary\Visit;
use App\Diary\VisitState;
use App\Identity\Account;
use App\Identity\Person;
use App\Look\Looks;
use App\Notes\NoteReport;
use App\Scripts\ScriptReport;
use App\Sharing\Share;
use App\Talks\TalkReport;

/**
 * One story over all centres, with who wrote each line. It is put together while the patient looks:
 * nothing is copied out of a centre. Another centre reads it only with a yes of the patient (App\Sharing).
 *
 * @phpstan-import-type Entry from StoryLines
 */
final readonly class Passport
{
    private const int MOST = 200;

    public function __construct(private LinkedFiles $files, private Looks $looks, private StoryLines $lines, private NoteReport $notes, private ScriptReport $scripts) {}

    /** @return array<string, mixed> */
    public function page(Account $account, ?string $personId): array
    {
        $family = $account->people()->oldest()->orderBy('id')->get();
        $person = $personId === null ? ($family->firstWhere('relation', 'self') ?? $family->first()) : ($family->firstWhere('id', $personId) ?? abort(404));

        if ($person === null) {
            return ['family' => [], 'person' => null, 'centres' => [], 'medicines' => [], 'allergies' => [], 'entries' => [], 'papers' => 0, 'room' => Papers::MOST, 'more' => false];
        }

        ['entries' => $entries, 'centres' => $centres] = $this->story($person);

        return [
            'family' => array_values($family->map(fn (Person $p): array => ['id' => $p->id, 'name' => $p->first_name])->all()),
            'person' => ['id' => $person->id, 'name' => $person->first_name, 'private' => $person->keepsSecrets(), 'adult' => $person->isAdult()],
            'centres' => $centres,
            ...$this->basics($person),
            'entries' => array_slice($entries, 0, self::MOST), 'more' => count($entries) > self::MOST, 'asked' => Share::waiting($account),
            'papers' => Paper::query()->where('person_id', $person->id)->count(), 'room' => Papers::MOST,
        ];
    }

    /**
     * What a patient lets a doctor read. Rules for young people count at the moment of looking.
     *
     * @param  list<string>  $shows  See packages/domain/share.json
     * @param  list<string>  $hides  Centres
     * @return array<string, mixed>
     */
    public function shared(Person $person, array $shows, array $hides): array
    {
        $kinds = ['basics' => ['medicine', 'script'], 'visits' => ['visit'], 'vitals' => ['vitals'], 'treatments' => ['treatment'], 'notes' => ['note'], 'papers' => ['paper']];
        $wanted = array_merge(...array_values(array_intersect_key($kinds, array_flip($shows))));
        $entries = array_values(array_map(fn (array $e): array => [...$e, 'visit' => null], array_filter($this->story($person, $hides)['entries'], fn (array $e): bool => in_array($e['kind'], $wanted, true))));
        $basics = in_array('basics', $shows, true) ? $this->basics($person) : ['medicines' => [], 'allergies' => []];

        return [...$basics, 'entries' => array_slice($entries, 0, self::MOST), 'more' => count($entries) > self::MOST];
    }

    /** @return array{medicines: list<array<string, mixed>>, allergies: list<array<string, mixed>>} */
    private function basics(Person $person): array
    {
        $own = OwnRecord::query()->where('person_id', $person->id)->latest()->get();

        return [
            'medicines' => array_values($own->where('kind', 'medicine')->map(fn (OwnRecord $r): array => ['id' => $r->id, ...$this->filled($r->details, ['how', 'since', 'from']), 'ended' => $r->ended_on])->all()),
            'allergies' => array_values($own->where('kind', 'allergy')->map(fn (OwnRecord $r): array => ['id' => $r->id, ...$this->filled($r->details, ['what'])])->all()),
        ];
    }

    /**
     * All lines of one person, newest first.
     *
     * @param  list<string>  $hides  Centres to leave out
     * @return array{entries: list<Entry>, centres: list<array{name: string, all: bool}>}
     */
    public function story(Person $person, array $hides = []): array
    {
        $entries = $this->own($person);
        $centres = [];

        foreach (CareLink::query()->with('person')->where('person_id', $person->id)->whereNotIn('for_centre_id', $hides)->oldest()->get() as $link) {
            $found = $this->files->inside($link, function (Centre $centre, CareLink $link): array {
                $name = $this->looks->of($centre)->name();

                return ['centre' => ['name' => $name, 'all' => $link->seesAll()], 'entries' => [...$this->visits($link, $centre, $name), ...($link->seesAll() ? $this->written($link, $centre, $name) : [])]];
            });

            if ($found !== null) {
                $centres[] = $found['centre'];
                array_push($entries, ...$found['entries']);
            }
        }

        usort($entries, fn (array $a, array $b): int => strcmp($b['at'], $a['at']));

        return ['entries' => $entries, 'centres' => $centres];
    }

    /** @return list<Entry> */
    private function own(Person $person): array
    {
        $papers = Paper::query()->where('person_id', $person->id)->get()->toBase()->map(fn (Paper $p): array => $this->lines->entry($p->id, 'paper', $p->day, $p->title, text: $p->kind));
        $medicines = OwnRecord::query()->where(['person_id' => $person->id, 'kind' => 'medicine'])->get()->toBase()
            ->filter(fn (OwnRecord $r): bool => ($r->details['since'] ?? '') !== '')
            ->map(fn (OwnRecord $r): array => $this->lines->entry($r->id, 'medicine', (string) ($r->details['since'] ?? ''), $r->details['name'], text: $r->details['how'] ?? null, ended: $r->ended_on));

        return [...array_values($papers->all()), ...array_values($medicines->all())];
    }

    /**
     * What the care team wrote, as far as it is for the patient. Remarks for the team and warning signs stay with the team.
     *
     * @return list<Entry>
     */
    private function written(CareLink $link, Centre $centre, string $name): array
    {
        $files = CareBook::filesOf($link->patient_id);

        return [...$this->lines->care($files, $centre, $name, self::MOST), ...$this->notes->forPatient($files, $centre, $name), ...$this->scripts->entries($files, $centre, $name), ...app(TalkReport::class)->forPatient($files, $centre, $name)];
    }

    /** Visits that are over. What comes next stands under Visits.
     * @return list<Entry>
     */
    private function visits(CareLink $link, Centre $centre, string $name): array
    {
        $visits = $this->files->seen($link)->with(['person', 'service'])->whereIn('state', [VisitState::Done, VisitState::Missed])->orderByDesc('starts_at')->limit(self::MOST)->get();
        // Only the words that this account wrote. The other parent may have written something else.
        $told = VisitForm::query()->whereIn('visit_id', $visits->where('link_id', $link->id)->modelKeys())->get()->keyBy('visit_id');

        return array_values($visits->toBase()->map(fn (Visit $v): array => $this->lines->entry(
            $v->id, 'visit', $this->lines->here($v->starts_at, $centre), $v->state === VisitState::Missed ? "{$v->service->name}, not there" : $v->service->name,
            text: $told->has($v->id) ? implode('. ', array_filter($told[$v->id]->health)) ?: null : null, by: $v->person->name, centre: $name, visit: ['link' => $link->id, 'id' => $v->id],
        ))->all());
    }

    /**
     * @param  array<string, string>  $details
     * @param  list<string>  $keys
     * @return array<string, string>
     */
    private function filled(array $details, array $keys): array
    {
        return ['name' => $details['name'], ...array_combine($keys, array_map(fn (string $k): string => $details[$k] ?? '', $keys))];
    }
}
