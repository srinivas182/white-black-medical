<?php

declare(strict_types=1);

namespace App\Wards;

use App\Access\Ability;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** The live part of the beds: what a bed has, what will be free soon, and how cleaning goes. No name of a patient stands here. */
final readonly class BedReport
{
    private const int DAYS = 14;

    public function __construct(private BedDesk $desk) {}

    /** @return ?array<string, mixed> Null: the function is off here */
    public function board(Centre $centre, StaffMember $me): ?array
    {
        if (! $this->desk->on($centre)) {
            return null;
        }

        $country = Country::of($centre->country);
        $sees = $me->may(Ability::SeeStays);
        $beds = $this->beds($centre, $sees);
        $today = $country->today()->toDateString();
        $soon = array_filter($beds, fn (array $b): bool => $b['state'] === 'taken' && $b['soon'] !== null && ($b['soon']['ready'] || $b['soon']['day'] <= $today));

        return [
            'at' => now()->setTimezone($country->timezone)->format('H:i'), 'marks' => $this->marks(), 'beds' => (object) array_column($beds, null, 'id'), 'soon' => $sees ? count($soon) : null, 'aim' => $this->aim(),
            'charts' => ['labels' => array_map(fn (Carbon $d): string => $d->format('j M'), $this->days($country)), 'clean' => $this->perDay($country, $this->cleanings($country)), 'waited' => $sees ? $this->perDay($country, $this->waits($country)) : null],
        ];
    }

    /**
     * For one person: every bed that can be used, or soon can.
     *
     * @param  ?string  $mine  The plan of this person. Its hold is not in the way
     * @return list<array<string, mixed>>
     */
    public function find(Centre $centre, ?string $mine): array
    {
        return array_values(array_filter(array_map(function (array $b) use ($mine): array {
            $b['held'] !== null && $b['held']['mine'] = $b['held']['plan'] === $mine;
            unset($b['held']['plan']);

            return $b;
        }, $this->beds($centre, true)), fn (array $b): bool => in_array($b['state'], ['open', 'cleaning'], true) || $b['soon'] !== null));
    }

    /** @return list<array{id: string, name: string}> */
    public function marks(): array
    {
        return array_values(BedMark::query()->where('active', true)->orderBy('name')->orderBy('id')->get()->map(fn (BedMark $m): array => ['id' => $m->id, 'name' => $m->name])->all());
    }

    public function aim(): ?int
    {
        return CleaningAim::query()->orderByDesc('id')->first()?->minutes;
    }

    /** @return array<string, mixed> For the card on the page of a planned day */
    public function plan(StayPlan $p, Centre $centre, StaffMember $me): array
    {
        $hold = BedHold::query()->where('plan_id', $p->id)->whereNull('ended_at')->first();
        $gives = $me->may(Ability::GiveBeds);

        return [
            'marks' => $this->marks(), 'wishes' => $p->wishes, 'ward' => $p->ward_id, 'beds' => $gives && $p->state === 'planned' ? $this->find($centre, $p->id) : [],
            'hold' => $hold === null || $p->state !== 'planned' ? null : ['place' => $this->place($hold->bed_id), 'atOnce' => $hold->at_once], 'can' => ['wish' => $gives || $me->may(Ability::PlanStays), 'hold' => $gives],
        ];
    }

    /** @return array<string, mixed> For the page of a stay */
    public function stay(Stay $s, Centre $centre, StaffMember $me): array
    {
        $gives = $me->may(Ability::GiveBeds);
        $open = in_array($s->state, ['asked', 'in'], true);

        return [
            'marks' => $this->marks(), 'wishes' => $s->wishes, 'ward' => $s->ward_id, 'likely' => $s->state === 'in' ? $s->likely_on : null, 'today' => Country::of($centre->country)->today()->toDateString(),
            'beds' => $gives && $open ? $this->find($centre, StayPlan::query()->where('stay_id', $s->id)->value('id')) : [],
            'can' => ['wish' => $open && ($gives || $me->may(Ability::AskStay)), 'likely' => $s->state === 'in' && ($gives || $me->may(Ability::AskStay) || $me->may(Ability::EndStays))],
        ];
    }

    /** @return array<string, mixed> The page for people who clean */
    public function cleaning(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $today = $country->today();
        $wards = Ward::query()->where('active', true)->pluck('name', 'id');
        $open = BedCleaning::query()->whereNull('done_at')->get()->keyBy('bed_id');
        $names = StaffMember::query()->pluck('name', 'id');
        $held = $this->desk->held();
        $aim = $this->aim();
        $rows = Bed::query()->where(['active' => true, 'state' => 'cleaning'])->whereIn('ward_id', $wards->keys())->get()->map(function (Bed $b) use ($wards, $open, $names, $held, $me, $today, $aim): array {
            $row = $open->get($b->id);
            $since = $row->dirty_at ?? $b->state_at ?? now();
            $minutes = (int) $since->diffInMinutes(now());
            $for = $held[$b->id] ?? null;

            return [
                'id' => $b->id, 'name' => $b->name, 'ward' => (string) $wards[$b->ward_id], 'minutes' => $minutes, 'first' => $b->clean_first, 'words' => $b->clean_words, 'late' => $aim !== null && $minutes > $aim, 'today' => $for !== null && BedDesk::counts($for['hold'], $for['plan'], $today->toDateString()),
                'by' => $row?->started_by === null ? null : (string) ($names[$row->started_by] ?? ''), 'mine' => $row?->started_by === $me->id, 'began' => $row?->started_at === null ? null : (int) $row->started_at->diffInMinutes(now()),
            ];
        })->sortBy(fn (array $r): string => sprintf('%d%d%09d%s', $r['first'] ? 0 : 1, $r['today'] ? 0 : 1, 999_999_999 - $r['minutes'], $r['id']))->values()->all();
        $done = BedCleaning::query()->where('clean', true)->where('done_at', '>=', $today)->get();

        return [
            'at' => now()->setTimezone($country->timezone)->format('H:i'), 'rows' => $rows, 'aim' => $aim, 'waits' => Stay::query()->where('state', 'asked')->count(),
            'done' => ['all' => $done->count(), 'mine' => $done->where('done_by', $me->id)->count(), 'middle' => self::middle($done->map(fn (BedCleaning $c): int => self::minutes($c->dirty_at, $c->done_at))->all())],
            'labels' => array_map(fn (Carbon $d): string => $d->format('j M'), $this->days($country)), 'chart' => $this->perDay($country, $this->cleanings($country)), 'can' => ['first' => $me->may(Ability::GiveBeds), 'aim' => $me->may(Ability::SetUpWards), 'setup' => $me->may(Ability::SetUpWards)],
        ];
    }

    /** @return list<array{id: string, name: string, ward: string, wardId: string, state: string, marks: list<string>, held: ?array{plan: string, day: string, counts: bool, mine: bool}, soon: ?array{ready: bool, day: ?string}, cleaner: bool}> */
    private function beds(Centre $centre, bool $sees): array
    {
        $today = Country::of($centre->country)->today()->toDateString();
        $wards = Ward::query()->where('active', true)->pluck('name', 'id');
        $lies = BedTime::query()->whereNull('until_at')->pluck('stay_id', 'bed_id');
        $stays = Stay::query()->whereKey($lies->values())->get(['id', 'ready_at', 'likely_on'])->keyBy('id');
        $held = $sees ? $this->desk->held() : [];
        $known = array_column($this->marks(), 'id');
        $begun = BedCleaning::query()->whereNull('done_at')->whereNotNull('started_at')->pluck('bed_id')->flip();

        return array_values(Bed::query()->where('active', true)->whereIn('ward_id', $wards->keys())->get()->toBase()->sortBy(fn (Bed $b): string => $wards[$b->ward_id].' '.$b->name, SORT_NATURAL)->map(function (Bed $b) use ($today, $wards, $lies, $stays, $held, $known, $begun, $sees): array {
            $stay = isset($lies[$b->id]) ? $stays->get($lies[$b->id]) : null;
            $for = $held[$b->id] ?? null;

            return [
                'id' => $b->id, 'name' => $b->name, 'ward' => (string) $wards[$b->ward_id], 'wardId' => $b->ward_id, 'state' => $stay === null ? $b->state : 'taken', 'marks' => array_values(array_intersect($known, $b->marks)),
                'held' => $for === null ? null : ['plan' => $for['plan']->id, 'day' => $for['plan']->day, 'counts' => BedDesk::counts($for['hold'], $for['plan'], $today), 'mine' => false],
                'soon' => ! $sees || $stay === null || ($stay->ready_at === null && $stay->likely_on === null) ? null : ['ready' => $stay->ready_at !== null, 'day' => $stay->likely_on],
                'cleaner' => $stay === null && $b->state === 'cleaning' && $begun->has($b->id),
            ];
        })->all());
    }

    private function place(string $bed): string
    {
        $of = Bed::query()->findOrFail($bed);

        return Ward::query()->whereKey($of->ward_id)->value('name').", bed {$of->name}";
    }

    /** @return list<Carbon> */
    private function days(Country $country): array
    {
        return array_map(fn (int $n): Carbon => $country->today()->subDays($n), range(self::DAYS - 1, 0));
    }

    /** @return list<array{at: Carbon, minutes: int}> From empty to clean */
    private function cleanings(Country $country): array
    {
        return array_values(BedCleaning::query()->where('clean', true)->where('done_at', '>=', $this->days($country)[0])->get()->map(fn (BedCleaning $c): array => ['at' => $c->done_at ?? now(), 'minutes' => self::minutes($c->dirty_at, $c->done_at)])->all());
    }

    /** @return list<array{at: Carbon, minutes: int}> From the question to the bed */
    private function waits(Country $country): array
    {
        return array_values(Stay::query()->where('in_at', '>=', $this->days($country)[0])->get(['id', 'asked_at', 'in_at'])->map(fn (Stay $s): array => ['at' => $s->in_at ?? now(), 'minutes' => self::minutes($s->asked_at, $s->in_at)])->all());
    }

    /**
     * The one in the middle for each day. One bed that waited a whole night says nothing about the others.
     *
     * @param  list<array{at: Carbon, minutes: int}>  $all
     * @return list<int>
     */
    private function perDay(Country $country, array $all): array
    {
        $by = (new Collection($all))->groupBy(fn (array $x): string => $x['at']->copy()->setTimezone($country->timezone)->toDateString());

        return array_map(fn (Carbon $d): int => self::middle(($by->get($d->toDateString()) ?? new Collection)->pluck('minutes')->all()) ?? 0, $this->days($country));
    }

    private static function minutes(Carbon $from, ?Carbon $until): int
    {
        return max(0, (int) $from->diffInMinutes($until ?? now()));
    }

    /** @param  array<array-key, mixed>  $numbers */
    private static function middle(array $numbers): ?int
    {
        return $numbers === [] ? null : (int) round((float) (new Collection($numbers))->median());
    }
}
