<?php

declare(strict_types=1);

namespace App\FirstHour;

use App\Access\Ability;
use App\AfterCare\AfterCarePages;
use App\AfterCare\CareFirst;
use App\Ambulances\AmbulanceAsk;
use App\Care\StoryLines;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\EmergencyBoard\BoardDesk;
use App\Patients\Patient;
use App\Trips\CardDoor;
use App\Trips\Trip;
use App\Trips\TripReport;
use App\Wards\AllergyWords;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The first hour in the shape that screens need.
 *
 * @phpstan-import-type Entry from StoryLines
 */
final readonly class ArrivalPages
{
    public function __construct(private HourRules $rules, private ArrivalBook $book, private HourFormDesk $forms, private TripReport $trips, private CardDoor $cards, private StoryLines $stories) {}

    /** For the menu: everybody who is here now. */
    public function waiting(): int
    {
        return Arrival::query()->where('state', 'on')->count();
    }

    /** @return array<string, mixed> */
    public function board(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $from = Carbon::now($country->timezone)->startOfWeek()->subWeeks($this->rules->number('weeks') - 1);
        $all = Arrival::query()->where(fn ($q) => $q->where('state', 'on')->orWhere('came_at', '>=', $from->copy()->utc()))->orderByDesc('came_at')->orderByDesc('number')->limit(3000)->get()->toBase();
        $open = $all->where('state', 'on');
        $names = $this->names();
        $tasks = ArrivalTask::query()->whereIn('arrival_id', $open->pluck('id'))->orderBy('place')->get()->toBase()->groupBy('arrival_id');
        $hands = ArrivalHandover::query()->whereIn('arrival_id', $open->pluck('id'))->whereNull('taken_at')->whereNull('back_at')->get()->keyBy('arrival_id');
        $weeks = array_map(fn (int $i): Carbon => $from->copy()->addWeeks($i), range(0, $this->rules->number('weeks') - 1));
        $month = $all->where('state', '<>', 'on')->where('came_at', '>=', now()->subDays($this->rules->number('listDays')));
        $crews = Trip::query()->whereIn('id', $open->pluck('trip_id')->filter())->where('state', 'on')->pluck('id')->flip();

        $rows = $open->map(function (Arrival $a) use ($tasks, $hands, $names, $country, $me, $crews): array {
            $of = $tasks->get($a->id) ?? new Collection;
            $late = $of->filter(fn (ArrivalTask $t): bool => $t->late());
            $next = $of->filter(fn (ArrivalTask $t): bool => $t->open())->sortBy(fn (ArrivalTask $t): string => $t->due_at?->toIso8601String() ?? '9')->first();
            $hand = $hands->get($a->id);

            return [
                ...$this->row($a, $names, $country), 'what' => $a->what, 'tasks' => ['all' => $of->whereNull('off_at')->count(), 'done' => $of->whereNotNull('done_at')->count(), 'late' => $late->count()],
                'next' => $next === null ? null : ['words' => $next->words, 'minutes' => $next->due_at === null ? null : (int) floor(now()->diffInMinutes($next->due_at))],
                'crew' => $a->trip_id !== null && $crews->has($a->trip_id), 'hand' => $hand === null ? null : ['by' => (string) $names->get($hand->made_by), 'mine' => $hand->made_by === $me->id, 'goes' => $hand->goes],
            ];
        });

        return [
            'at' => $this->time(now(), $country), 'board' => app(BoardDesk::class)->on($centre), 'forms' => $this->mayForms($me), 'sets' => HourForm::query()->where('kind', 'set')->whereNotNull('signed_at')->whereNull('off_at')->count(), 'handover' => $this->forms->handover() !== null,
            // Something late first, then a handover that waits, then who is here longest. This is no order of how ill somebody is.
            'open' => array_values($rows->sortBy(fn (array $r): string => ($r['tasks']['late'] > 0 ? '0' : ($r['hand'] !== null || $r['crew'] ? '1' : '2')).$r['came'])->all()),
            // Null: not here. Else how many wait for the words of the care team about what was done.
            'after' => app(CareFirst::class)->on($centre) ? app(AfterCarePages::class)->team() : null,
            'coming' => $this->coming($country),
            'old' => array_values($month->take(40)->map(fn (Arrival $a): array => $this->row($a, $names, $country))->all()),
            'parts' => $this->parts($month->where('ended_why', '<>', 'wrong')),
            'weeks' => ['labels' => array_map(fn (Carbon $w): string => $w->format('j M'), $weeks), 'values' => array_map(fn (Carbon $w): int => $all->where('ended_why', '<>', 'wrong')->filter(fn (Arrival $a): bool => $a->came_at->gte($w) && $a->came_at->lt($w->copy()->addWeek()))->count(), $weeks)],
            'done' => $month->where('state', 'over')->count(),
        ];
    }

    /** @return array<string, mixed> */
    public function one(string $id, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $a = Arrival::query()->findOrFail($id);
        $names = $this->names();
        $on = $a->state === 'on';
        $trip = $a->trip_id === null ? null : Trip::query()->find($a->trip_id);
        $ask = $a->ambulance_ask_id === null ? null : AmbulanceAsk::query()->find($a->ambulance_ask_id);
        $patient = $a->patient_id === null ? null : Patient::query()->withoutGlobalScope('real')->find($a->patient_id);
        $tasks = ArrivalTask::query()->where('arrival_id', $a->id)->orderBy('place')->get()->toBase();
        $lines = ArrivalLine::query()->where('arrival_id', $a->id)->orderBy('id')->get()->toBase();
        $hands = ArrivalHandover::query()->where('arrival_id', $a->id)->whereNull('back_at')->orderBy('created_at')->get()->toBase();
        $form = $this->forms->handover();
        $used = $tasks->pluck('form_id')->filter()->flip();
        $crew = $trip === null ? null : $this->trips->page($trip, $centre, $me);
        $card = $on ? $this->cards->readArrived($a, $me) : null;

        return [
            ...$this->row($a, $names, $country), 'at' => $this->time(now(), $country), 'clock' => $a->came_at->toIso8601String(), 'tick' => now()->toIso8601String(), 'who' => $a->who, 'what' => $a->what, 'read' => $this->book->newest($a), 'mine' => $a->with_id === $me->id, 'board' => app(BoardDesk::class)->on($centre),
            'patient' => $patient === null ? null : ['id' => $patient->id, 'file' => $patient->file_number, 'born' => $patient->birth_date, 'allergies' => AllergyWords::ofFile($patient->id, $country), 'opens' => $me->may(Ability::SeePatients)],
            // Somebody of the crew cannot take over from the own crew.
            'crew' => $crew === null ? null : [...array_intersect_key($crew, array_flip(['number', 'state', 'crew', 'taken', 'lines', 'read'])), 'mayTake' => $on && $crew['state'] === 'on' && ! $crew['mine']],
            'ambulance' => $ask === null ? null : ['number' => $ask->number, 'words' => $ask->words, 'call' => $ask->call, 'from' => $ask->from_place['name']],
            'card' => $card === null ? null : [...$card, 'until' => $this->time(Carbon::parse($card['until']), $country)],
            'mustNot' => $this->mustNot($lines, $names, $country),
            'tasks' => array_values($tasks->map(fn (ArrivalTask $t): array => [
                'id' => $t->id, 'kind' => $t->kind, 'words' => $t->words, 'state' => $t->done_at !== null ? 'done' : ($t->off_at !== null ? 'not' : 'open'), 'late' => $on && $t->late(), 'due' => $t->due_at === null ? null : ['at' => $this->time($t->due_at, $country), 'minutes' => (int) floor(now()->diffInMinutes($t->due_at))],
                'after' => $t->done_at === null ? null : (int) $a->came_at->diffInMinutes($t->done_at), 'over' => $t->done_at !== null && $t->due_at !== null && $t->done_at->gt($t->due_at), 'by' => ($by = $t->done_by ?? $t->off_by) === null ? null : (string) $names->get($by), 'ended' => ($end = $t->done_at ?? $t->off_at) === null ? null : $this->time($end, $country), 'end' => $t->end_words,
            ])->all()),
            'sets' => ! $on ? [] : array_values(HourForm::query()->where('kind', 'set')->whereNotNull('signed_at')->whereNull('off_at')->get()->toBase()->sortBy(fn (HourForm $f): string => mb_strtolower($f->name))->map(fn (HourForm $f): array => ['id' => $f->id, 'name' => $f->name, 'many' => count($f->lines), 'open' => $used->has($f->id), 'signed' => (string) $names->get($f->signed_by)])->all()),
            'form' => $form === null ? null : ['id' => $form->id, 'fields' => array_map(fn (array $l): array => ['key' => $l['key'], 'title' => $l['words'], 'help' => $l['help'], 'must' => $l['must']], $form->lines), 'signed' => (string) $names->get($form->signed_by)],
            'hands' => array_values($hands->map(fn (ArrivalHandover $h): array => ['id' => $h->id, 'body' => $h->body, 'goes' => $h->goes, 'by' => (string) $names->get($h->made_by), 'mine' => $h->made_by === $me->id, 'at' => $this->time($h->created_at, $country), 'taken' => $h->taken_at === null ? null : ['by' => (string) $names->get($h->taken_by), 'at' => $this->time($h->taken_at, $country)]])->all()),
            'after' => ! $on && $a->ended_why !== 'wrong' && app(CareFirst::class)->on($centre),
            'lines' => array_values($lines->map(fn (ArrivalLine $l): array => ['id' => $l->id, 'kind' => $l->kind, 'body' => (object) $l->body, 'by' => (string) $names->get($l->made_by), 'at' => $this->time($l->created_at, $country), 'after' => (int) $a->came_at->diffInMinutes($l->created_at)])->all()),
            'trips' => $on && $trip === null ? array_values(array_filter($this->coming($country), fn (array $c): bool => $c['kind'] === 'trip')) : [],
        ];
    }

    /** @return array<string, mixed> */
    public function formsPage(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $names = $this->names();
        $all = HourForm::query()->whereIn('kind', ['set', 'handover'])->whereNull('off_at')->orderByRaw('signed_at is null desc')->orderByDesc('created_at')->get()->toBase();
        $used = ArrivalTask::query()->whereNotNull('form_id')->distinct()->get(['arrival_id', 'form_id', 'centre_id'])->countBy('form_id');

        return [
            'me' => $me->id, 'can' => ['write' => $me->may(Ability::WriteHourForms), 'sign' => $me->may(Ability::SignHourForms)], 'most' => ['set' => $this->rules->number('setLines'), 'handover' => $this->rules->number('handoverFields'), 'minutes' => $this->rules->number('mostMinutes')],
            'forms' => array_values($all->map(fn (HourForm $f): array => [
                'id' => $f->id, 'kind' => $f->kind, 'name' => $f->name, 'lines' => $f->lines, 'by' => (string) $names->get($f->made_by), 'byId' => $f->made_by, 'at' => $this->time($f->created_at, $country), 'replaces' => $f->replaces_id !== null, 'used' => (int) ($used[$f->id] ?? 0),
                'signed' => $f->signed_at === null ? null : ['by' => (string) $names->get($f->signed_by), 'at' => $this->time($f->signed_at, $country)],
            ])->all()),
        ];
    }

    /**
     * For the story of a patient, when somebody knows which file it is.
     *
     * @param  list<string>  $files
     * @return list<Entry>
     */
    public function entries(array $files, Centre $centre, string $name): array
    {
        $names = $this->names();

        return array_values(Arrival::query()->whereIn('patient_id', $files)->where(fn ($q) => $q->whereNull('ended_why')->orWhere('ended_why', '<>', 'wrong'))->latest('came_at')->limit(50)->get()->toBase()
            ->map(fn (Arrival $a): array => $this->stories->entry($a->id, 'trip', $this->stories->here($a->came_at, $centre), "Emergency department, number {$a->number}", text: $a->state === 'on' ? 'Is there now' : ($a->ended_words ?? $this->rules->ends[(string) $a->ended_why]), by: (string) $names->get($a->with_id), centre: $name))->all());
    }

    /**
     * @param  Collection<int, ArrivalLine>  $lines
     * @param  Collection<array-key, mixed>  $names
     * @return list<array<string, mixed>>
     */
    private function mustNot(Collection $lines, Collection $names, Country $country): array
    {
        $gone = $lines->where('kind', 'notso')->map(fn (ArrivalLine $l): string => (string) $l->body['of'])->flip();

        return array_values($lines->where('kind', 'mustnot')->reject(fn (ArrivalLine $l): bool => $gone->has($l->key))
            ->map(fn (ArrivalLine $l): array => ['key' => $l->key, 'words' => $l->body['words'], 'from' => $l->body['from'], 'by' => (string) $names->get($l->made_by), 'at' => $this->time($l->created_at, $country)])->all());
    }

    private function mayForms(StaffMember $me): bool
    {
        return $me->may(Ability::WriteHourForms) || $me->may(Ability::SignHourForms);
    }

    /** @return Collection<array-key, mixed> */
    private function names(): Collection
    {
        return StaffMember::query()->get()->pluck('name', 'id');
    }

    /** @return list<array<string, mixed>> Trips of own crews, and ambulances that were asked for, to an own door */
    private function coming(Country $country): array
    {
        $trips = ArrivalBook::coming()->whereNotIn('id', Arrival::query()->whereNotNull('trip_id')->pluck('trip_id'))->orderBy('started_at')->limit($this->rules->number('trips'))->get()->toBase();
        $asks = AmbulanceAsk::query()->whereIn('state', ['taken', 'way', 'there', 'left', 'arrived', 'handed'])->where('created_at', '>', now()->subDay())->whereNotIn('id', Arrival::query()->whereNotNull('ambulance_ask_id')->pluck('ambulance_ask_id'))->orderBy('created_at')->limit(100)->get()->toBase()
            ->filter(fn (AmbulanceAsk $k): bool => ($k->to_place['typed'] ?? true) === false)->take($this->rules->number('trips'));

        return [
            ...array_values($trips->map(fn (Trip $t): array => ['kind' => 'trip', 'id' => $t->id, 'number' => $t->number, 'name' => $t->name(), 'age' => $t->who['age'], 'here' => true, 'over' => $t->state !== 'on', 'due' => $t->due_at === null || $t->state !== 'on' ? null : ['at' => $this->time($t->due_at, $country), 'minutes' => (int) round(now()->diffInMinutes($t->due_at))]])->all()),
            ...array_values($asks->map(fn (AmbulanceAsk $k): array => ['kind' => 'ask', 'id' => $k->id, 'number' => $k->number, 'name' => $k->who['name'], 'age' => '', 'here' => in_array($k->state, ['left', 'arrived', 'handed'], true), 'over' => $k->state === 'handed', 'due' => null])->all()),
        ];
    }

    /**
     * @param  Collection<array-key, mixed>  $names
     * @return array<string, mixed>
     */
    private function row(Arrival $a, Collection $names, Country $country): array
    {
        return [
            'id' => $a->id, 'number' => $a->number, 'name' => $a->name(), 'age' => $a->who['age'], 'way' => $a->way, 'came' => $this->time($a->came_at, $country), 'minutes' => (int) $a->came_at->diffInMinutes($a->ended_at ?? now()), 'with' => (string) $names->get($a->with_id), 'filed' => $a->patient_id !== null, 'state' => $a->state,
            'ended' => $a->ended_at === null ? null : ['at' => $this->time($a->ended_at, $country), 'why' => $a->ended_why === null ? 'Taken over' : $this->rules->ends[$a->ended_why], 'words' => $a->ended_words],
        ];
    }

    /**
     * The middle of how long it took after the door, in minutes. Only times are counted, nothing about a patient.
     *
     * @param  Collection<int, Arrival>  $of
     * @return list<array{name: string, value: int}>
     */
    private function parts(Collection $of): array
    {
        $first = ArrivalLine::query()->whereIn('arrival_id', $of->pluck('id'))->whereIn('kind', ['values', 'set'])->orderBy('id')->get(['id', 'centre_id', 'arrival_id', 'kind', 'created_at'])->groupBy('kind')->map(fn (Collection $l): Collection => $l->unique('arrival_id')->pluck('created_at', 'arrival_id'));
        $out = [];

        foreach (['Until the first set is open' => fn (Arrival $a): ?Carbon => $first->get('set')?->get($a->id), 'Until something is measured' => fn (Arrival $a): ?Carbon => $first->get('values')?->get($a->id), 'Until the next place takes over' => fn (Arrival $a): ?Carbon => $a->state === 'over' ? $a->ended_at : null] as $name => $at) {
            $all = $of->map(fn (Arrival $a): ?int => ($t = $at($a)) === null ? null : max(0, (int) $a->came_at->diffInMinutes($t)))->filter(fn (?int $m): bool => $m !== null);
            $all->isEmpty() || $out[] = ['name' => $name, 'value' => (int) round((float) $all->median())];
        }

        return $out;
    }

    private function time(Carbon $at, Country $country): string
    {
        return $at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i');
    }
}
