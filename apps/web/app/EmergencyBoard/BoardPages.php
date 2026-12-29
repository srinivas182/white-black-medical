<?php

declare(strict_types=1);

namespace App\EmergencyBoard;

use App\Access\Ability;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\FirstHour\Arrival;
use App\FirstHour\ArrivalBook;
use App\FirstHour\ArrivalLine;
use App\FirstHour\ArrivalTask;
use App\FirstHour\HourForm;
use App\FirstHour\HourFormDesk;
use App\FirstHour\HourRules;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** The board in the shape that screens need. */
final readonly class BoardPages
{
    public function __construct(private HourRules $rules, private HourFormDesk $forms) {}

    /** @return array<string, mixed> */
    public function board(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $form = $this->forms->sorting();
        $open = Arrival::query()->where('state', 'on')->orderBy('came_at')->orderBy('number')->get()->toBase();
        $ids = $open->pluck('id');
        $sorts = $this->newest($ids);
        $forms = HourForm::query()->whereIn('id', $sorts->pluck('form_id')->unique())->get()->keyBy('id');
        $lines = ArrivalLine::query()->whereIn('arrival_id', $ids)->whereIn('kind', ['doctor', 'mustnot', 'notso', 'who', 'file'])->orderBy('id')->get()->toBase()->groupBy('arrival_id');
        $tasks = ArrivalTask::query()->whereIn('arrival_id', $ids)->whereNull('done_at')->whereNull('off_at')->get()->toBase()->groupBy('arrival_id');
        $names = $this->names();
        $rows = array_values($open->map(function (Arrival $a) use ($sorts, $forms, $lines, $tasks, $names, $country, $form): array {
            $of = $lines->get($a->id) ?? new Collection;
            $doctor = $of->where('kind', 'doctor')->last();
            /** @var ?ArrivalSort $sort */
            $sort = $sorts->get($a->id);
            $signed = $sort === null ? [] : $forms->firstOrFail('id', $sort->form_id)->lines;
            $place = $sort === null ? 0 : (int) array_search($sort->line, array_column($signed, 'key'), true);
            $left = fn (?Carbon $at): ?int => $at === null || $doctor !== null ? null : (int) floor(now()->diffInMinutes($at));
            $found = $a->unnamed && $a->who['name'] !== '' ? $of->whereIn('kind', ['who', 'file'])->first(fn (ArrivalLine $l): bool => $l->kind === 'file' || ($l->body['name'] ?? '') !== '') : null;

            return [
                'id' => $a->id, 'number' => $a->number, 'name' => $a->name(), 'age' => $a->who['age'], 'sex' => $a->who['sex'], 'unknown' => $a->who['name'] === '', 'what' => $a->what, 'minutes' => (int) $a->came_at->diffInMinutes(now()), 'with' => (string) $names->get($a->with_id), 'bay' => $a->bay_id,
                // From today's order of the hospital. An old colour is shown, and somebody has to look again.
                'colour' => $sort === null ? null : ['key' => $sort->line, 'form' => $sort->form_id, 'colour' => $signed[$place]['kind'], 'name' => $signed[$place]['words'], 'place' => $place, 'old' => $sort->form_id !== $form?->id, 'by' => (string) $names->get($sort->made_by), 'at' => $this->time($sort->created_at, $country), 'words' => $sort->words, 'see' => $left($sort->see_by), 'again' => $left($sort->again_by)],
                'doctor' => $doctor === null ? null : ['name' => (string) $doctor->body['name'], 'at' => $this->time($doctor->created_at, $country)],
                'found' => $found === null ? null : $this->time($found->created_at, $country),
                'mustNot' => $of->where('kind', 'mustnot')->reject(fn (ArrivalLine $l): bool => $of->where('kind', 'notso')->contains(fn (ArrivalLine $n): bool => $n->body['of'] === $l->key))->isNotEmpty(),
                'late' => ($tasks->get($a->id) ?? new Collection)->filter(fn (ArrivalTask $t): bool => $t->late())->count(),
            ];
        })->all());

        return [
            'at' => $this->time(now(), $country), 'form' => $form === null ? null : $this->colours($form), 'rows' => $rows, 'bays' => $this->bays($country), 'setup' => $me->may(Ability::WriteHourForms) || $me->may(Ability::SignHourForms),
            'me' => $me->may(Ability::SignHourForms) ? $me->name : '', 'past' => $this->past(),
            'coming' => ArrivalBook::coming()->where('state', 'on')->whereNotIn('id', Arrival::query()->whereNotNull('trip_id')->select('trip_id'))->count(),
        ];
    }

    /** @return array<string, mixed> */
    public function setup(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $names = $this->names();

        return [
            'me' => $me->id, 'can' => ['write' => $me->may(Ability::WriteHourForms), 'sign' => $me->may(Ability::SignHourForms)], 'most' => ['colours' => $this->rules->number('mostColours'), 'minutes' => $this->rules->number('mostMinutes'), 'bays' => $this->rules->number('mostBays')],
            'forms' => array_values(HourForm::query()->where('kind', 'sort')->whereNull('off_at')->orderByRaw('signed_at is null desc')->orderByDesc('created_at')->get()->toBase()->map(fn (HourForm $f): array => [
                ...$this->colours($f), 'by' => (string) $names->get($f->made_by), 'byId' => $f->made_by, 'at' => $this->time($f->created_at, $country), 'signed' => $f->signed_at === null ? null : ['by' => (string) $names->get($f->signed_by), 'at' => $this->time($f->signed_at, $country)],
            ])->all()),
            'bays' => $this->bays($country),
        ];
    }

    /** @return array<string, mixed> */
    public function band(string $id, Centre $centre): array
    {
        $a = Arrival::query()->findOrFail($id);

        return ['id' => $a->id, 'number' => $a->number, 'name' => $a->name(), 'unknown' => $a->who['name'] === '', 'age' => $a->who['age'], 'sex' => $a->who['sex'], 'came' => $this->time($a->came_at, Country::of($centre->country)), 'on' => $a->state === 'on'];
    }

    /** @return array{id: string, lines: list<array{key: string, colour: string, name: string, help: string, minutes: ?int, again: ?int}>} */
    private function colours(HourForm $f): array
    {
        return ['id' => $f->id, 'lines' => array_map(fn (array $l): array => ['key' => $l['key'], 'colour' => $l['kind'], 'name' => $l['words'], 'help' => $l['help'], 'minutes' => $l['minutes'], 'again' => $l['again'] ?? null], $f->lines)];
    }

    /** @return list<array{id: string, name: string, many: bool, dirty: ?int, since: ?string}> */
    private function bays(Country $country): array
    {
        $bays = ArrivalBay::query()->whereNull('off_at')->orderBy('place')->get()->toBase();
        // Who has left the department has left the bay too. The first hour does not know bays.
        $last = Arrival::query()->whereIn('bay_id', $bays->where('many', false)->pluck('id'))->where('state', '<>', 'on')->where('ended_at', '>', now()->subDays(7))->selectRaw('bay_id, max(ended_at) as at')->groupBy('bay_id')->pluck('at', 'bay_id');

        return array_values($bays->map(function (ArrivalBay $b) use ($last, $country): array {
            $left = $last->has($b->id) ? Carbon::parse((string) $last->get($b->id)) : null;
            $since = $b->dirty_since ?? ($left !== null && ($b->ready_at === null || $left->gt($b->ready_at)) ? $left : null);

            return ['id' => $b->id, 'name' => $b->name, 'many' => $b->many, 'dirty' => $since === null ? null : (int) $since->diffInMinutes(now()), 'since' => $since === null ? null : $this->time($since, $country)];
        })->all());
    }

    /**
     * 30 days: how long until somebody gave a colour, until a doctor was there, and how often that was inside the minutes of the hospital.
     *
     * @return array{sorted: ?int, doctor: ?int, colours: list<array{name: string, colour: string, many: int, timed: int, inTime: int, middle: ?int}>}
     */
    private function past(): array
    {
        $all = Arrival::query()->where('state', '<>', 'on')->where(fn (Builder $q) => $q->whereNull('ended_why')->orWhere('ended_why', '<>', 'wrong'))->where('came_at', '>=', now()->subDays($this->rules->number('listDays')))->orderByDesc('came_at')->limit(3000)->get(['id', 'centre_id', 'came_at'])->toBase()->keyBy('id');
        $sorts = ArrivalSort::query()->whereIn('arrival_id', $all->keys())->orderBy('id')->get(['id', 'centre_id', 'arrival_id', 'form_id', 'line', 'see_by', 'created_at'])->toBase()->groupBy('arrival_id');
        $doctors = ArrivalLine::query()->whereIn('arrival_id', $all->keys())->where('kind', 'doctor')->groupBy('arrival_id')->selectRaw('arrival_id, min(created_at) as at')->pluck('at', 'arrival_id')->map(fn (mixed $at): Carbon => Carbon::parse((string) $at));
        $middle = fn (Collection $of): ?int => $of->isEmpty() ? null : (int) round((float) $of->median());
        $wait = fn (string $id): int => max(0, (int) $all[$id]->came_at->diffInMinutes($doctors[$id]));
        $forms = HourForm::query()->whereIn('id', $sorts->flatten(1)->pluck('form_id')->unique())->get()->keyBy('id');
        // The colour that counted when the doctor came. Else the last one.
        $counted = $sorts->map(fn (Collection $s, string $id): ArrivalSort => $s->last(fn (ArrivalSort $x): bool => ! $doctors->has($id) || $x->created_at->lte($doctors[$id])) ?? $s->firstOrFail());
        $rows = $counted->groupBy(function (ArrivalSort $s) use ($forms): string {
            $lines = $forms->firstOrFail('id', $s->form_id)->lines;
            $line = $lines[(int) array_search($s->line, array_column($lines, 'key'), true)];

            return "{$line['kind']}/{$line['words']}";
        });
        $order = array_flip(array_map(fn (array $l): string => "{$l['kind']}/{$l['words']}", $this->forms->sorting()->lines ?? []));

        return [
            'sorted' => $middle($sorts->map(fn (Collection $s, string $id): int => max(0, (int) $all[$id]->came_at->diffInMinutes($s->firstOrFail()->created_at)))), 'doctor' => $middle($doctors->map(fn (Carbon $at, string $id): int => $wait($id))),
            'colours' => array_values($rows->sortBy(fn (Collection $s, string $name): int => $order[$name] ?? 99)->map(function (Collection $s, string $name) use ($doctors, $wait, $middle): array {
                [$colour, $words] = explode('/', $name, 2);
                $timed = $s->filter(fn (ArrivalSort $x): bool => $x->see_by !== null && $doctors->has($x->arrival_id));

                return ['name' => $words, 'colour' => $colour, 'many' => $s->count(), 'timed' => $timed->count(), 'inTime' => $timed->filter(fn (ArrivalSort $x): bool => $x->see_by !== null && $doctors[$x->arrival_id]->lte($x->see_by))->count(), 'middle' => $middle($s->filter(fn (ArrivalSort $x): bool => $doctors->has($x->arrival_id))->map(fn (ArrivalSort $x): int => $wait($x->arrival_id)))];
            })->all()),
        ];
    }

    /**
     * @param  Collection<int, string>  $ids
     * @return Collection<string, ArrivalSort>
     */
    private function newest(Collection $ids): Collection
    {
        /** @var Collection<string, ArrivalSort> */
        return ArrivalSort::query()->whereIn('id', ArrivalSort::query()->whereIn('arrival_id', $ids)->groupBy('arrival_id')->selectRaw('max(id)'))->get()->toBase()->keyBy('arrival_id');
    }

    /** @return Collection<array-key, mixed> */
    private function names(): Collection
    {
        return StaffMember::query()->get()->pluck('name', 'id');
    }

    private function time(Carbon $at, Country $country): string
    {
        return $at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i');
    }
}
