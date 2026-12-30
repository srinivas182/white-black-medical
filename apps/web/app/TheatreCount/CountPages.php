<?php

declare(strict_types=1);

namespace App\TheatreCount;

use App\Access\Ability;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Specialists\SpecialistBook;
use App\Theatre\TheatreCase;
use App\Theatre\TheatreRules;
use App\Wards\Stay;
use App\Wards\WardGate;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** The count and the samples of one operation, the list of the hospital, and the samples that nobody has yet. */
final readonly class CountPages
{
    public function __construct(private CountRules $rules, private CountDesk $desk, private TheatreRules $theatre, private SpecialistBook $people, private WardGate $gate) {}

    /** @return array<string, mixed> */
    public function case(string $id, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $case = TheatreCase::query()->with(['patient', 'arrival'])->findOrFail($id);
        $file = $case->file();
        abort_unless($this->gate->shows($centre, $me, $file === null ? null : Stay::query()->whereIn('state', ['asked', 'in'])->where('patient_id', $file->id)->first()?->ward_id), 404);
        $file === null || $this->people->read('theatre', $file, $me);
        $lines = CountLine::of($id);
        $s = CountState::of($lines);
        $list = CountList::now();
        $gone = $lines->where('kind', 'undo')->map(fn (CountLine $l): int => (int) $l->body['of'])->all();
        $settled = $s->last?->kind === 'settle' ? $s->last : null;
        $names = StaffMember::query()->pluck('name', 'id');

        return [
            'id' => $id, 'name' => $case->name(), 'number' => $file?->file_number, 'born' => $file?->birth_date, 'what' => $case->what, 'side' => $case->side, 'day' => $case->day, 'signed' => $case->closed_at !== null, 'may' => $me->may(Ability::CheckTheatre) && $case->closed_at === null && $case->off_at === null, 'carry' => $me->may(Ability::CheckTheatre) && $case->off_at === null,
            'state' => $s->state, 'off' => $s->off, 'want' => array_map(fn (string $n): array => ['name' => $n, 'n' => $s->want[$n]], array_keys($s->want)), 'list' => $list?->body,
            'settled' => $settled === null ? null : [...$settled->body, 'at' => $this->time($settled->created_at, $country)],
            'lines' => array_values($lines->reverse()->map(fn (CountLine $l): array => ['id' => $l->id, 'kind' => $l->kind, 'words' => $this->say($l), 'bad' => $l->kind === 'count' && $this->off($l) !== '', 'by' => $l->body['staff'], 'second' => $l->body['second'], 'at' => $this->time($l->created_at, $country), 'gone' => in_array($l->id, $gone, true)])->all()),
            'noSample' => $lines->contains('kind', 'nosample'), 'samples' => $this->samples(Sample::query()->with(['case.patient', 'case.arrival'])->where('case_id', $id)->orderBy('number')->get()->toBase(), $names, $country),
            'people' => $this->helpers($me), 'doctors' => array_values(StaffMember::query()->where('status', 'active')->get()->filter(fn (StaffMember $m): bool => $m->may(Ability::Operate))->sortBy('name')->map(fn (StaffMember $m): array => ['id' => $m->id, 'name' => $m->name])->all()), 'surgeon' => $case->surgeon_id,
        ];
    }

    /** @return array<string, mixed> */
    public function list(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $names = StaffMember::query()->pluck('name', 'id');

        return ['me' => $me->id, 'most' => ['items' => $this->rules->number('items'), 'times' => $this->rules->number('times')], 'can' => ['write' => $me->may(Ability::WriteTheatreForms), 'sign' => $me->may(Ability::SignCounts)], 'chart' => $this->chart($country),
            'lists' => array_values(CountList::query()->whereNull('off_at')->orderByRaw('signed_at is null desc')->get()->map(fn (CountList $l): array => ['id' => $l->id, ...$l->body, 'by' => (string) $names->get($l->made_by), 'byId' => $l->made_by, 'at' => $this->time($l->created_at, $country), 'signed' => $l->signed_at === null ? null : ['by' => (string) $names->get((string) $l->signed_by), 'at' => $this->time($l->signed_at, $country)]])->all())];
    }

    /** @return array<string, mixed> Every sample that the laboratory has not, oldest first */
    public function waiting(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $names = StaffMember::query()->pluck('name', 'id');
        $open = Sample::query()->with(['case.patient', 'case.arrival'])->whereNull('off_at')->whereNull('here_at')->orderBy('created_at')->limit($this->rules->number('mostRows'))->get()->toBase();
        $done = Sample::query()->with(['case.patient', 'case.arrival'])->whereNull('off_at')->whereNotNull('here_at')->orderByDesc('here_at')->limit(20)->get()->toBase();
        $days = array_map(fn (int $n): string => $country->today()->subDays($n)->toDateString(), array_reverse(range(0, $this->rules->number('days') - 1)));
        $all = Sample::query()->whereNull('off_at')->where('created_at', '>=', Carbon::parse($days[0], $country->timezone)->utc())->get(['id', 'centre_id', 'created_at', 'here_at'])->toBase()->groupBy(fn (Sample $s): string => $s->created_at->copy()->setTimezone($country->timezone)->toDateString());
        $of = fn (bool $here): array => array_map(fn (string $d): int => ($all->get($d) ?? new Collection)->filter(fn (Sample $s): bool => ($s->here_at !== null) === $here)->count(), $days);

        return ['may' => $me->may(Ability::CheckTheatre), 'open' => $this->samples($open, $names, $country), 'done' => $this->samples($done, $names, $country), 'chart' => ['labels' => array_map(fn (string $d): string => Carbon::parse($d)->format('j M'), $days), 'here' => $of(true), 'open' => $of(false)]];
    }

    /** @return array<string, mixed> For the label */
    public function label(string $id, Centre $centre): array
    {
        $country = Country::of($centre->country);
        $s = Sample::query()->with(['case.patient', 'case.arrival'])->whereNull('off_at')->findOrFail($id);

        return [...$this->samples(new Collection([$s]), StaffMember::query()->pluck('name', 'id'), $country)[0], 'born' => $s->case->file()?->birth_date, 'operation' => $s->case->what, 'all' => Sample::query()->where('case_id', $s->case_id)->whereNull('off_at')->count()];
    }

    /**
     * For the list of operations.
     *
     * @param  list<string>  $cases
     * @return array<string, string> Operation => state of its count
     */
    public function states(array $cases): array
    {
        return CountLine::query()->whereIn('case_id', $cases)->orderBy('id')->get()->toBase()->groupBy('case_id')->map(fn (Collection $l): string => CountState::of($l)->state)->all();
    }

    public function waits(): int
    {
        return Sample::query()->whereNull('off_at')->whereNull('here_at')->count();
    }

    /** @return ?array{state: string, words: string, samples: int, waits: int, asked: bool} For the page of the operation */
    public function short(TheatreCase $case, Centre $centre): ?array
    {
        if (! $this->desk->on($centre)) {
            return null;
        }

        $lines = CountLine::of($case->id);
        $s = CountState::of($lines);
        $samples = Sample::query()->where('case_id', $case->id)->whereNull('off_at')->get();

        return ['state' => $s->state, 'words' => $s->words(), 'samples' => $samples->count(), 'waits' => $samples->whereNull('here_at')->count(), 'asked' => $samples->isNotEmpty() || $lines->contains('kind', 'nosample')];
    }

    /**
     * For "download my data": what was counted, and what was taken out.
     *
     * @return array{count: string, samples: list<array{what: string, side: string, sent_to: ?string}>}
     */
    public function mine(TheatreCase $case): array
    {
        $s = CountState::of(CountLine::of($case->id));

        return ['count' => match ($s->state) {
            'right' => 'The last count was right', 'settled' => "The last count was not right. {$s->words()}. ".($s->last?->body['words'] ?? ''), 'without' => 'Nobody counted here. '.($s->last?->body['why'] ?? ''), default => 'Not written down here',
        }, 'samples' => array_values(Sample::query()->where('case_id', $case->id)->whereNull('off_at')->orderBy('number')->get()->map(fn (Sample $x): array => ['what' => $x->what, 'side' => $this->theatre->sides[$x->side], 'sent_to' => $x->gone_to])->all())];
    }

    /**
     * Last counts of the last days: right at once, not right at first, not counted.
     *
     * @return array{labels: list<string>, right: list<int>, wrong: list<int>, without: list<int>}
     */
    private function chart(Country $country): array
    {
        $days = array_map(fn (int $n): string => $country->today()->subDays($n)->toDateString(), array_reverse(range(0, $this->rules->number('days') - 1)));
        $cases = TheatreCase::query()->whereNotNull('closed_at')->where('day', '>=', $days[0])->get(['id', 'centre_id', 'day']);
        $lines = CountLine::query()->whereIn('case_id', $cases->modelKeys())->orderBy('id')->get()->toBase()->groupBy('case_id');
        $out = ['right' => array_fill(0, count($days), 0), 'wrong' => array_fill(0, count($days), 0), 'without' => array_fill(0, count($days), 0)];
        $at = array_flip($days);

        foreach ($cases as $c) {
            $of = $lines->get($c->id) ?? new Collection;
            $s = CountState::of($of)->state;

            if (! isset($at[$c->day]) || $s === 'none') {
                continue;
            }

            $out[$s === 'without' ? 'without' : ($of->contains(fn (CountLine $l): bool => $l->kind === 'count' && $this->off($l) !== '') ? 'wrong' : 'right')][$at[$c->day]]++;
        }

        return ['labels' => array_map(fn (string $d): string => Carbon::parse($d)->format('j M'), $days), 'right' => array_values($out['right']), 'wrong' => array_values($out['wrong']), 'without' => array_values($out['without'])];
    }

    /**
     * @param  Collection<int, Sample>  $samples
     * @param  Collection<array-key, mixed>  $names
     * @return list<array<string, mixed>>
     */
    private function samples(Collection $samples, Collection $names, Country $country): array
    {
        $late = now()->subHours($this->rules->number('waitHours'));

        return array_values($samples->map(fn (Sample $s): array => ['id' => $s->id, 'case' => $s->case_id, 'patient' => $s->case->name(), 'file' => $s->case->file()?->file_number, 'number' => $s->number, 'code' => $s->code, 'what' => $s->what, 'side' => $s->side, 'keep' => $s->keep, 'over' => $s->over, 'by' => (string) $names->get($s->made_by), 'second' => (string) $names->get($s->second_id), 'at' => $this->time($s->created_at, $country),
            'gone' => $s->gone_at === null ? null : ['who' => (string) $s->gone_who, 'to' => (string) $s->gone_to, 'by' => (string) $names->get((string) $s->gone_by), 'at' => $this->time($s->gone_at, $country)], 'here' => $s->here_at === null ? null : ['number' => $s->here_number, 'by' => (string) $names->get((string) $s->here_by), 'at' => $this->time($s->here_at, $country)], 'off' => $s->off_words, 'late' => $s->here_at === null && $s->off_at === null && $s->created_at->lt($late)])->all());
    }

    /** @return list<array{id: string, name: string}> */
    private function helpers(StaffMember $me): array
    {
        return array_values(StaffMember::query()->where('status', 'active')->whereKeyNot($me->id)->get()->filter(fn (StaffMember $m): bool => $m->may(Ability::CheckTheatre))->sortBy('name')->map(fn (StaffMember $m): array => ['id' => $m->id, 'name' => $m->name])->all());
    }

    private function off(CountLine $l): string
    {
        return implode(', ', array_map(fn (array $f): string => "{$f['name']} {$f['found']} of {$f['want']}", array_filter($l->body['found'], fn (array $f): bool => $f['found'] !== $f['want'])));
    }

    private function say(CountLine $l): string
    {
        $b = $l->body;

        return match ($l->kind) {
            'in' => implode(', ', array_map(fn (array $i): string => "{$i['n']} {$i['name']}", $b['items'])), 'count' => $b['time'].': '.($this->off($l) === '' ? 'right' : $this->off($l)), 'undo' => (string) $b['words'], 'without' => (string) $b['why'],
            'settle' => ($b['picture'] ? 'A picture was made. ' : '')."{$b['words']} Decided by {$b['doctor']}", 'team' => "{$b['goes']} goes, {$b['comes']} takes over", 'nosample' => 'Nothing was taken out for a laboratory',
        };
    }

    private function time(Carbon $at, Country $country): string
    {
        return $at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i');
    }
}
