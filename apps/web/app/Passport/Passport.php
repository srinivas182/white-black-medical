<?php

declare(strict_types=1);

namespace App\Passport;

use App\Booking\CareLink;
use App\Booking\LinkedFiles;
use App\Booking\VisitForm;
use App\Care\CareBook;
use App\Care\Treatment;
use App\Care\VitalSigns;
use App\Centres\Centre;
use App\Country\Country;
use App\Diary\Visit;
use App\Diary\VisitState;
use App\Identity\Account;
use App\Identity\Person;
use App\Look\Looks;
use Illuminate\Support\Carbon;

/**
 * One story over all centres, with who wrote each line. It is put together while the patient looks:
 * nothing is copied out of a centre, and no centre sees what another one wrote.
 *
 * @phpstan-type Entry array{id: string, kind: string, at: string, title: string, text: ?string, values: ?object, items: list<array{name: string, count: int, batch: string}>, by: ?string, centre: ?string, corrected: bool, visit: ?array{link: string, id: string}, ended: ?string}
 */
final readonly class Passport
{
    private const int MOST = 200;

    public function __construct(private LinkedFiles $files, private Looks $looks) {}

    /** @return array<string, mixed> */
    public function page(Account $account, ?string $personId): array
    {
        $family = $account->people()->oldest()->orderBy('id')->get();
        $person = $personId === null ? ($family->firstWhere('relation', 'self') ?? $family->first()) : ($family->firstWhere('id', $personId) ?? abort(404));

        if ($person === null) {
            return ['family' => [], 'person' => null, 'centres' => [], 'medicines' => [], 'allergies' => [], 'entries' => [], 'papers' => 0, 'room' => Papers::MOST, 'more' => false];
        }

        ['entries' => $entries, 'centres' => $centres] = $this->story($person);
        $own = OwnRecord::query()->where('person_id', $person->id)->latest()->get();

        return [
            'family' => array_values($family->map(fn (Person $p): array => ['id' => $p->id, 'name' => $p->first_name])->all()),
            'person' => ['id' => $person->id, 'name' => $person->first_name, 'private' => $person->keepsSecrets(), 'adult' => $person->isAdult()],
            'centres' => $centres,
            'medicines' => array_values($own->where('kind', 'medicine')->map(fn (OwnRecord $r): array => ['id' => $r->id, ...$this->filled($r->details, ['how', 'since', 'from']), 'ended' => $r->ended_on])->all()),
            'allergies' => array_values($own->where('kind', 'allergy')->map(fn (OwnRecord $r): array => ['id' => $r->id, ...$this->filled($r->details, ['what'])])->all()),
            'entries' => array_slice($entries, 0, self::MOST), 'more' => count($entries) > self::MOST,
            'papers' => Paper::query()->where('person_id', $person->id)->count(), 'room' => Papers::MOST,
        ];
    }

    /**
     * All lines of one person, newest first.
     *
     * @return array{entries: list<Entry>, centres: list<array{name: string, all: bool}>}
     */
    public function story(Person $person): array
    {
        $entries = $this->own($person);
        $centres = [];

        foreach (CareLink::query()->with('person')->where('person_id', $person->id)->oldest()->get() as $link) {
            $found = $this->files->inside($link, function (Centre $centre, CareLink $link): array {
                $name = $this->looks->of($centre)->name();

                return ['centre' => ['name' => $name, 'all' => $link->seesAll()], 'entries' => [...$this->visits($link, $centre, $name), ...($link->seesAll() ? $this->care($link, $centre, $name) : [])]];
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
        $papers = Paper::query()->where('person_id', $person->id)->get()->toBase()->map(fn (Paper $p): array => $this->entry($p->id, 'paper', $p->day, $p->title, text: $p->kind));
        $medicines = OwnRecord::query()->where(['person_id' => $person->id, 'kind' => 'medicine'])->get()->toBase()
            ->filter(fn (OwnRecord $r): bool => ($r->details['since'] ?? '') !== '')
            ->map(fn (OwnRecord $r): array => $this->entry($r->id, 'medicine', (string) ($r->details['since'] ?? ''), $r->details['name'], text: $r->details['how'] ?? null, ended: $r->ended_on));

        return [...array_values($papers->all()), ...array_values($medicines->all())];
    }

    /** Visits that are over. What comes next stands under Visits.
     * @return list<Entry>
     */
    private function visits(CareLink $link, Centre $centre, string $name): array
    {
        $visits = $this->files->seen($link)->with(['person', 'service'])->whereIn('state', [VisitState::Done, VisitState::Missed])->orderByDesc('starts_at')->limit(self::MOST)->get();
        // Only the words that this account wrote. The other parent may have written something else.
        $told = VisitForm::query()->whereIn('visit_id', $visits->where('link_id', $link->id)->modelKeys())->get()->keyBy('visit_id');

        return array_values($visits->toBase()->map(fn (Visit $v): array => $this->entry(
            $v->id, 'visit', $this->here($v->starts_at, $centre), $v->state === VisitState::Missed ? "{$v->service->name}, not there" : $v->service->name,
            text: $told->has($v->id) ? implode('. ', array_filter($told[$v->id]->health)) ?: null : null, by: $v->person->name, centre: $name, visit: ['link' => $link->id, 'id' => $v->id],
        ))->all());
    }

    /**
     * Values and treatments as they count now. A line that was taken out may be about somebody else, so it is not shown.
     * Notes for the team and warning signs stay with the team.
     *
     * @return list<Entry>
     */
    private function care(CareLink $link, Centre $centre, string $name): array
    {
        $files = CareBook::filesOf($link->patient_id);
        $sets = VitalSigns::query()->with('person')->whereIn('patient_id', $files)->orderByDesc('taken_at')->limit(self::MOST)->get();
        $replaced = $sets->pluck('corrects_id')->filter()->flip();
        $treatments = Treatment::query()->with('person')->whereIn('patient_id', $files)->latest()->limit(self::MOST)->get();
        $undone = $treatments->pluck('undoes_id')->filter()->flip();

        return [
            ...array_values($sets->toBase()->filter(fn (VitalSigns $v): bool => $v->values !== [] && ! $replaced->has($v->id))
                ->map(fn (VitalSigns $v): array => $this->entry($v->id, 'vitals', $this->here($v->taken_at, $centre), 'Measured', values: (object) $v->values, by: $v->person->name, centre: $name, corrected: $v->corrects_id !== null))->all()),
            ...array_values($treatments->toBase()->filter(fn (Treatment $t): bool => $t->undoes_id === null && ! $undone->has($t->id))
                ->map(fn (Treatment $t): array => $this->entry($t->id, 'treatment', $this->here($t->created_at, $centre), $t->what, items: $t->items, by: $t->person->name, centre: $name))->all()),
        ];
    }

    /**
     * @param  list<array{name: string, count: int, batch: string}>  $items
     * @param  ?array{link: string, id: string}  $visit
     * @return Entry
     */
    private function entry(string $id, string $kind, string $at, string $title, ?string $text = null, ?object $values = null, array $items = [], ?string $by = null, ?string $centre = null, bool $corrected = false, ?array $visit = null, ?string $ended = null): array
    {
        return ['id' => $id, 'kind' => $kind, 'at' => $at, 'title' => $title, 'text' => $text ?: null, 'values' => $values, 'items' => $items, 'by' => $by, 'centre' => $centre, 'corrected' => $corrected, 'visit' => $visit, 'ended' => $ended];
    }

    private function here(Carbon $at, Centre $centre): string
    {
        return $at->copy()->setTimezone(Country::of($centre->country)->timezone)->format('Y-m-d H:i');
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
