<?php

declare(strict_types=1);

namespace App\AfterHome;

use App\Access\Ability;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\GoingHome\HomeDesk;
use App\GoingHome\HomePages;
use App\GoingHome\HomePaper;
use App\Patients\Deaths;
use App\Specialists\SpecialistBook;
use App\Wards\Stay;
use App\Wards\WardGate;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * For the hospital: whom to call today, which things are not there, and which report nobody has read.
 *
 * @phpstan-type Thing array{id: int, name: string, from: string, phone: string, needed: ?string, back: ?string, state: string, words: string, by: string, at: string, late: bool}
 */
final readonly class AfterPages
{
    public function __construct(private AfterRules $rules, private NextPages $next, private HomePages $home, private SpecialistBook $people, private WardGate $gate) {}

    /** For the menu: answers from home that worry, and nobody has looked. */
    public function waiting(): int
    {
        $lines = AfterLine::query()->whereIn('kind', ['said', 'called', 'seen'])->where('created_at', '>', now()->subDays($this->rules->number('backDays')))->get();
        $seen = $lines->where('kind', 'seen')->map(fn (AfterLine $l): int => (int) $l->body['of'])->flip();

        return $lines->filter(fn (AfterLine $l): bool => $l->kind !== 'seen' && $l->body['look'] === true && ! $seen->has($l->id))->count();
    }

    /** @return array<string, mixed> */
    public function board(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $today = $country->today()->toDateString();
        $rule = AfterRule::now();
        $known = AfterLine::query()->where('kind', 'thing')->distinct()->pluck('stay_id')->merge(NextReport::query()->whereNull('off_at')->pluck('stay_id'))->unique();
        $since = now()->subDays($this->rules->number('backDays') + ($rule->body['days'] ?? 0));
        $stays = Stay::query()->with(['patient' => fn ($q) => $q->withoutGlobalScope('real')])->where(fn ($q) => $q->where(fn ($r) => $r->where('state', 'gone')->whereNotIn('way', ['died', 'mistake'])->where('ended_at', '>', $since))->orWhere(fn ($r) => $r->where('state', 'in')->whereIn('id', $known)))->orderBy('ended_at')->orderBy('id')->get()->toBase();
        $dead = Deaths::among(array_values($stays->pluck('patient_id')->map(strval(...))->all()));
        $here = Stay::query()->where('state', 'in')->whereIn('patient_id', $stays->pluck('patient_id'))->pluck('id', 'patient_id');
        $stays = $stays->filter(fn (Stay $s): bool => ! $dead->has($s->patient_id) && $this->gate->shows($centre, $me, $s->ward_id));
        $lines = AfterLine::query()->whereIn('stay_id', $stays->pluck('id'))->orderBy('id')->get()->toBase()->groupBy('stay_id');
        $reports = NextReport::query()->whereIn('stay_id', $stays->pluck('id'))->whereNull('off_at')->orderBy('created_at')->get()->toBase()->groupBy('stay_id');
        $doors = NextDoor::query()->whereIn('report_id', $reports->flatten()->pluck('id'))->orderBy('created_at')->get()->toBase()->groupBy('report_id');
        $asking = $this->asking($doors->flatten()->pluck('id')->map(strval(...))->all());
        $app = $this->home->inApp(array_values($stays->pluck('patient_id')->map(strval(...))->all()));
        $papers = HomePaper::query()->whereIn('stay_id', $stays->pluck('id'))->whereNotNull('signed_at')->whereNull('off_at')->pluck('stay_id')->flip();
        $rows = [];

        foreach ($stays as $s) {
            $mine = $lines->get($s->id) ?? new Collection;
            $things = $this->things($mine, $country, $today);
            $of = $reports->get($s->id) ?? new Collection;
            $signed = $of->first(fn (NextReport $r): bool => $r->signed_at !== null);
            $check = $this->check($s, $rule, $mine, $centre, $today, $here->has($s->patient_id) && $here->get($s->patient_id) !== $s->id);
            $rows[] = ['id' => $s->id, 'name' => $s->patient->name(), 'number' => $s->patient->file_number, 'gone' => $s->ended_at?->copy()->setTimezone($country->timezone)->toDateString(), 'inApp' => $app->has($s->patient_id) && $papers->has($s->id), ...$check,
                'things' => count(array_filter($things, fn (array $t): bool => in_array($t['state'], ['wanted', 'asked'], true))), 'thingsLate' => count(array_filter($things, fn (array $t): bool => $t['late'])),
                'report' => $this->state($signed, $of->contains(fn (NextReport $r): bool => $r->signed_at === null), $signed === null ? new Collection : ($doors->get($signed->id) ?? new Collection), $rule), 'questions' => $signed === null ? 0 : ($doors->get($signed->id) ?? new Collection)->sum(fn (NextDoor $d): int => $asking[$d->id] ?? 0)];
        }

        return ['rows' => $rows, 'today' => $today, 'rule' => $rule === null ? null : ['days' => $rule->body['days'], 'tries' => $rule->body['tries']], 'chart' => $this->chart($rows, $country)];
    }

    /** @return array<string, mixed> */
    public function file(string $id, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $today = $country->today()->toDateString();
        $stay = Stay::query()->with(['patient' => fn ($q) => $q->withoutGlobalScope('real')])->findOrFail($id);
        abort_unless(HomeDesk::goes($stay) && $this->gate->shut($centre, $me, 'stay', $stay->id) === null, 404);
        $this->people->read('after', $stay->patient, $me);
        $rule = AfterRule::now();
        $lines = AfterDesk::lines($stay->id);
        $reports = NextReport::query()->where('stay_id', $stay->id)->whereNull('off_at')->orderBy('created_at')->get();
        $signed = $reports->first(fn (NextReport $r): bool => $r->signed_at !== null);
        $draft = $reports->first(fn (NextReport $r): bool => $r->signed_at === null);
        $paper = HomePaper::query()->where('stay_id', $stay->id)->whereNotNull('signed_at')->whereNull('off_at')->first();
        $seen = $lines->where('kind', 'seen')->keyBy(fn (AfterLine $l): int => (int) $l->body['of']);
        $words = fn (string $kind): string => $paper === null ? '' : implode("\n", array_column(array_filter($paper->lines, fn (array $l): bool => $l['kind'] === $kind), 'words'));
        $contact = $paper === null ? null : array_values(array_filter($paper->lines, fn (array $l): bool => $l['kind'] === 'contact'))[0] ?? null;
        $again = Stay::query()->where(['state' => 'in', 'patient_id' => $stay->patient_id])->whereKeyNot($stay->id)->exists();

        return [
            'stay' => $stay->id, 'patient' => $this->people->who($stay->patient), 'gone' => $stay->ended_at === null ? null : NextPages::time($stay->ended_at, $country), 'today' => $today, 'died' => Deaths::has($stay->patient_id), 'paper' => $paper !== null, 'inApp' => $paper !== null && $this->home->inApp([$stay->patient_id])->isNotEmpty(),
            'can' => ['write' => $me->may(Ability::WriteHomePages), 'sign' => $me->may(Ability::SignHomePages)],
            'rule' => $rule === null ? null : ['id' => $rule->id, ...$rule->body], ...$this->check($stay, $rule, $lines, $centre, $today, $again),
            'steps' => array_values($lines->whereIn('kind', ['asked', 'said', 'called', 'missed', 'stop'])->reverse()->map(fn (AfterLine $l): array => ['id' => $l->id, 'kind' => $l->kind, 'by' => $l->by, 'at' => NextPages::time($l->created_at, $country), 'words' => (string) ($l->body['words'] ?? ''), 'who' => $l->body['who'] ?? null, 'agreed' => $l->body['agreed'] ?? null, 'answers' => $l->body['answers'] ?? [], 'look' => (bool) ($l->body['look'] ?? false),
                'seen' => ($s = $seen->get($l->id)) === null ? null : ['words' => (string) $s->body['words'], 'by' => $s->by, 'at' => NextPages::time($s->created_at, $country)]])->all()),
            'things' => $this->things($lines, $country, $today),
            'report' => $signed === null ? null : $this->next->report($signed, $country), 'draft' => $draft === null ? null : $this->next->report($draft, $country), 'doors' => $signed === null ? [] : $this->next->doors($signed, $country, true),
            // A beginning from the page of the patient, so nobody writes it twice.
            'begin' => ['for' => $words('why'), 'done' => $words('done'), 'contact' => ['name' => (string) ($contact['words'] ?? ''), 'phone' => (string) ($contact['phone'] ?? '')]],
        ];
    }

    /** @return array<string, mixed> */
    public function rules(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $names = StaffMember::query()->pluck('name', 'id');

        return ['me' => $me->id, 'can' => ['write' => $me->may(Ability::WriteHomePages), 'sign' => $me->may(Ability::SignHomePages)], 'rules' => array_values(AfterRule::query()->whereNull('off_at')->orderByRaw('signed_at is null desc')->get()->map(fn (AfterRule $r): array => [
            'id' => $r->id, ...$r->body, 'by' => (string) $names->get($r->made_by), 'byId' => $r->made_by, 'at' => NextPages::time($r->created_at, $country), 'signed' => $r->signed_at === null ? null : ['by' => (string) $names->get((string) $r->signed_by), 'at' => NextPages::time($r->signed_at, $country)]])->all())];
    }

    /**
     * @param  Collection<int, AfterLine>  $lines
     * @return list<Thing>
     */
    public function things(Collection $lines, Country $country, string $today): array
    {
        $steps = $lines->where('kind', 'step')->groupBy(fn (AfterLine $l): int => (int) $l->body['of']);

        return array_values($lines->where('kind', 'thing')->map(function (AfterLine $t) use ($steps, $country, $today): array {
            $last = $steps->get($t->id)?->last();
            $state = (string) ($last?->body['state'] ?? 'wanted');
            [$needed, $back] = [$t->body['needed'], $t->body['back']];

            return ['id' => $t->id, 'name' => (string) $t->body['name'], 'from' => (string) $t->body['from'], 'phone' => (string) $t->body['phone'], 'needed' => $needed, 'back' => $back, 'state' => $state, 'words' => (string) ($last?->body['words'] ?? ''), 'by' => $last->by ?? $t->by, 'at' => NextPages::time($last->created_at ?? $t->created_at, $country),
                'late' => (in_array($state, ['wanted', 'asked'], true) && $needed !== null && $needed < $today) || (in_array($state, ['there', 'shown'], true) && $back !== null && $back < $today)];
        })->all());
    }

    /**
     * @param  Collection<int, AfterLine>  $lines
     * @return array{check: string, due: ?string, tries: int}
     */
    private function check(Stay $s, ?AfterRule $rule, Collection $lines, Centre $centre, string $today, bool $again): array
    {
        $said = $lines->whereIn('kind', ['said', 'called'])->last();
        $seen = $lines->where('kind', 'seen')->map(fn (AfterLine $l): int => (int) $l->body['of']);
        $tries = $lines->where('kind', 'missed')->count();
        $due = $rule === null || $s->state !== 'gone' ? null : AfterDesk::day($s, $rule, $centre);
        // Words of a patient also need a person who reads them, even when every answer is good.
        $worry = $lines->contains(fn (AfterLine $l): bool => in_array($l->kind, ['said', 'called'], true) && $l->body['look'] === true && ! $seen->contains($l->id));
        $read = $said !== null && $said->kind === 'said' && ! $said->body['look'] && $said->body['words'] !== '' && ! $seen->contains($said->id);
        $zone = Country::of($centre->country)->timezone;
        $asked = $lines->where('kind', 'asked')->last();

        return ['due' => $due, 'tries' => $tries, 'check' => match (true) {
            $s->state === 'in' => 'inside',
            $worry => 'look',
            $read => 'read',
            $said !== null => 'done',
            $lines->contains('kind', 'stop') => 'stop',
            $again => 'again',
            $rule === null || $due === null => 'none',
            $due > $today => 'soon',
            $tries >= $rule->body['tries'] => 'lost',
            // The whole first day belongs to the patient. From the next morning somebody calls.
            $asked !== null && $tries === 0 && $asked->created_at->copy()->setTimezone($zone)->toDateString() >= $today => 'asked',
            default => 'call',
        }];
    }

    /** @param  Collection<int, NextDoor>  $doors */
    private function state(?NextReport $signed, bool $draft, Collection $doors, ?AfterRule $rule): string
    {
        if ($signed === null) {
            return $draft ? 'draft' : 'none';
        }

        $live = $doors->whereIn('state', ['asked', 'yes', 'open']);
        $open = $live->where('state', 'open');

        return match (true) {
            $live->contains('state', 'yes') => 'yes',
            $open->contains(fn (NextDoor $d): bool => $d->read_at === null && $rule !== null && $d->opened_at !== null && $d->opened_at->copy()->addDays($rule->body['readDays'])->isPast()) => 'late',
            $open->contains(fn (NextDoor $d): bool => $d->read_at === null) => 'sent',
            $live->contains('state', 'asked') => 'asked',
            $open->isNotEmpty() => 'read',
            $doors->contains('state', 'no') => 'no',
            default => 'signed',
        };
    }

    /**
     * @param  array<array-key, string>  $doors
     * @return array<string, int> Questions of the next doctor that nobody has answered
     */
    private function asking(array $doors): array
    {
        $out = [];

        foreach (NextLook::query()->whereIn('door_id', $doors)->whereIn('what', ['asked', 'answered'])->get() as $l) {
            $out[$l->door_id] = ($out[$l->door_id] ?? 0) + ($l->what === 'asked' ? 1 : -1);
        }

        return $out;
    }

    /**
     * By the day on which it was due.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array{labels: list<string>, reached: list<int>, not: list<int>, open: list<int>}
     */
    private function chart(array $rows, Country $country): array
    {
        $many = $this->rules->number('chartDays');
        $days = array_map(fn (int $n): Carbon => $country->today()->subDays($many - 1 - $n), range(0, $many - 1));
        $on = fn (string ...$checks): array => array_map(fn (Carbon $d): int => count(array_filter($rows, fn (array $r): bool => $r['due'] === $d->toDateString() && in_array($r['check'], $checks, true))), $days);

        return ['labels' => array_map(fn (Carbon $d): string => $d->format('j M'), $days), 'reached' => $on('done', 'look', 'read'), 'not' => $on('stop', 'lost', 'again'), 'open' => $on('call', 'asked')];
    }
}
