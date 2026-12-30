<?php

declare(strict_types=1);

namespace App\Wards;

use App\Access\Ability;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Diary\DaysAway;
use App\Diary\Visit;
use App\GoingHome\HomeDesk;
use App\HospitalDay\DayPages;
use App\MedicineRound\GivingPages;
use App\Specialists\SpecialistBook;
use App\StayMedicines\MedicinePages;
use App\WardStock\CupboardPages;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** The pages of the beds. Names come only when somebody asks for them. */
final readonly class WardReport
{
    public function __construct(private WardRules $rules, private StayDesk $desk, private SpecialistBook $book, private WardGate $gate, private BedReport $beds, private RoundPages $rounds, private CaseReport $cases, private PaperPages $papers, private ShiftPages $shift, private DayPages $day, private MedicinePages $medicines, private CupboardPages $cupboards, private GivingPages $giving) {}

    /** For the menu: who waits for a bed, or which bed waits for a cleaner. */
    public function waiting(StaffMember $me, Centre $centre): int
    {
        return $this->shift->waiting($centre, $me) + $this->day->waiting($centre, $me) + $this->medicines->waiting($centre, $me) + $this->cupboards->waiting($centre, $me) + $this->giving->waiting($centre, $me) + $this->papers->waiting($centre, $me) + $this->cases->waiting($centre, $me) + $this->rounds->waiting($centre, $me) + $this->gate->waiting($centre, $me) + ($me->may(Ability::GiveBeds) ? Stay::query()->where('state', 'asked')->count() : 0) + ($me->may(Ability::CleanBeds) ? Bed::query()->where(['active' => true, 'state' => 'cleaning'])->count() : 0);
    }

    /** @return array<string, mixed> */
    public function board(Centre $centre, StaffMember $me, bool $names): array
    {
        $country = Country::of($centre->country);
        $names = $names && $me->may(Ability::SeeStays);
        $wards = Ward::query()->where('active', true)->orderBy('name')->get();
        $beds = Bed::query()->where('active', true)->whereIn('ward_id', $wards->modelKeys())->get()->toBase()->sortBy(fn (Bed $b): string => $b->name, SORT_NATURAL)->groupBy('ward_id');
        $times = BedTime::query()->whereNull('until_at')->get()->keyBy('bed_id');
        $stays = Stay::query()->with($names ? ['patient' => fn ($q) => $q->withoutGlobalScope('real')] : [])->whereIn('state', ['asked', 'in'])->orderBy('asked_at')->orderBy('id')->get()->keyBy('id');
        $duties = $this->now();
        $sees = $me->may(Ability::SeeStays);
        // Names only of the wards where this person works now.
        $shown = fn (?string $ward): bool => $names && $this->gate->shows($centre, $me, $ward);
        $rows = [];

        foreach ($wards as $w) {
            $of = $beds->get($w->id) ?? new Collection;
            $rows[] = [
                'id' => $w->id, 'name' => $w->name, 'kind' => $w->kind, 'onDuty' => $duties[$w->id] ?? [], 'beds' => array_values($of->map(function (Bed $b) use ($times, $stays, $shown, $sees): array {
                    $stay = ($t = $times->get($b->id)) === null ? null : $stays->get($t->stay_id);

                    return [
                        'id' => $b->id, 'name' => $b->name, 'state' => $stay === null ? $b->state : 'taken', 'words' => $stay === null ? $b->words : '', 'minutes' => $stay === null && $b->state !== 'open' && $b->state_at !== null ? (int) $b->state_at->diffInMinutes(now()) : null,
                        // Whoever only cleans sees that somebody lies there, and nothing else.
                        'stay' => $stay === null || ! $sees ? null : ['id' => $stay->id, 'number' => $stay->number, 'ready' => $stay->ready_at !== null, 'days' => (int) ($stay->in_at ?? now())->diffInDays(now()), 'name' => $shown($b->ward_id) ? $stay->patient->name() : null],
                    ];
                })->all()),
            ];
        }

        $all = array_merge([], ...array_column($rows, 'beds'));
        $count = fn (string $state): int => count(array_filter($all, fn (array $b): bool => $b['state'] === $state));

        return [
            'wards' => $rows, 'names' => $names, 'counts' => ['all' => count($all), 'free' => $count('open'), 'taken' => $count('taken'), 'cleaning' => $count('cleaning'), 'shut' => $count('repair') + $count('closed')],
            'asked' => $sees ? array_values($stays->where('state', 'asked')->map(fn (Stay $s): array => ['id' => $s->id, 'number' => $s->number, 'minutes' => (int) $s->asked_at->diffInMinutes(now()), 'ward' => $wards->firstWhere('id', $s->ward_id)?->name, 'name' => $shown($s->ward_id) ? $s->patient->name() : null])->all()) : [],
            'days' => $this->days($country), 'can' => $this->can($me), 'live' => $this->beds->board($centre, $me),
        ];
    }

    /** @return array<string, mixed> */
    public function ask(Centre $centre): array
    {
        $country = Country::of($centre->country);

        return [
            'people' => array_map(fn (Visit $v): array => ['id' => $v->id, 'name' => $v->patient->name(), 'number' => $v->patient->file_number, 'born' => $v->patient->birth_date, 'service' => $v->service->name, 'doctor' => $v->person->name, 'state' => $v->state->value, 'since' => $this->time($v->arrived_at ?? $v->starts_at, $country)], $this->desk->here()),
            'wards' => array_values(Ward::query()->where('active', true)->orderBy('name')->get()->map(fn (Ward $w): array => ['id' => $w->id, 'name' => $w->name])->all()),
        ];
    }

    /** @return array<string, mixed> */
    public function stay(string $id, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $s = Stay::query()->with(['patient' => fn ($q) => $q->withoutGlobalScope('real')])->findOrFail($id);
        $this->book->read('stay', $s->patient, $me);
        $names = StaffMember::query()->pluck('name', 'id');
        $wards = Ward::query()->pluck('name', 'id');
        $times = BedTime::query()->where('stay_id', $s->id)->orderBy('from_at')->orderBy('id')->get();
        $beds = Bed::query()->whereKey($times->pluck('bed_id'))->get()->keyBy('id');
        $place = fn (string $bed): string => ($b = $beds->get($bed)) === null ? '' : "{$wards[$b->ward_id]}, bed {$b->name}";
        $line = fn (string $what, ?Carbon $at, ?string $by, string $words = ''): ?array => $at === null ? null : ['what' => $what, 'at' => $this->time($at, $country), 'sort' => $at->getPreciseTimestamp(3), 'by' => (string) ($names[$by] ?? ''), 'words' => $words];
        $reads = $me->may(Ability::ReadStays);
        $lines = array_filter([
            $line('Asked for a bed', $s->asked_at, $s->asked_by), ...$times->map(fn (BedTime $t, int $i): ?array => $line($i === 0 ? "Came into {$place($t->bed_id)}" : "Moved to {$place($t->bed_id)}", $t->from_at, $t->given_by, $t->why))->all(),
            $line('Said that the patient may go', $s->ready_at, $s->ready_by), $line($s->state === 'no' ? 'No stay' : (string) ($this->rules->ways[$s->way ?? ''] ?? ''), $s->ended_at, $s->ended_by, $reads ? (string) $s->end_words : ''),
        ]);
        usort($lines, fn (array $a, array $b): int => $a['sort'] <=> $b['sort']);
        $now = $times->firstWhere('until_at', null);

        return [
            'id' => $s->id, 'number' => $s->number, 'state' => $s->state, 'died' => $s->way === 'died', 'coming' => StayPlan::query()->where('stay_id', $s->id)->value('id'), 'patient' => $this->book->who($s->patient), 'why' => $reads ? $s->why : null, 'wish' => $s->ward_id === null ? null : $wards[$s->ward_id], 'place' => $now === null ? null : $place($now->bed_id),
            'since' => $s->in_at === null ? null : $this->time($s->in_at, $country), 'days' => $s->in_at === null ? null : (int) $s->in_at->diffInDays($s->ended_at ?? now()), 'ready' => $s->ready_at !== null, 'lines' => array_map(fn (array $l): array => array_diff_key($l, ['sort' => 0]), $lines),
            // Null: taking people in is not turned on here.
            'admission' => app(AdmissionDesk::class)->on($centre) ? app(AdmissionReport::class)->short($s->id) : null,
            'free' => in_array($s->state, ['asked', 'in'], true) && $me->may(Ability::GiveBeds) ? $this->free($wards) : [], 'can' => $this->can($me), 'files' => $me->may(Ability::SeePatients), 'goes' => HomeDesk::goes($s),
            'family' => app(NewsDesk::class)->on($centre),
            // From paper. Stays readable when the switch is off again. Not for the desk.
            'paper' => $me->may(Ability::UseWardPaper) ? $this->papers->ofStay($s->id, $country) : [],
            'find' => app(BedDesk::class)->on($centre) ? $this->beds->stay($s, $centre, $me) : null,
        ];
    }

    /** @return array<string, mixed> */
    public function setup(Centre $centre, StaffMember $me): array
    {
        $beds = Bed::query()->where('active', true)->get()->toBase()->sortBy(fn (Bed $b): string => $b->name, SORT_NATURAL)->groupBy('ward_id');
        $needs = WardNeed::query()->get()->toBase()->groupBy('ward_id');

        return [
            'wards' => array_values(Ward::query()->orderByDesc('active')->orderBy('name')->get()->map(fn (Ward $w): array => [
                'id' => $w->id, 'name' => $w->name, 'kind' => $w->kind, 'active' => $w->active, 'beds' => array_values(($beds->get($w->id) ?? new Collection)->map(fn (Bed $b): array => ['id' => $b->id, 'name' => $b->name, 'state' => $b->state, 'marks' => $b->marks])->all()),
                'needs' => (object) ($needs->get($w->id) ?? new Collection)->pluck('many', 'shift_id')->all(),
            ])->all()),
            'shifts' => $this->shifts(), 'most' => $this->rules->mostBeds, 'marks' => app(BedDesk::class)->on($centre) ? $this->beds->marks() : null, 'aim' => $this->beds->aim(), 'can' => $this->can($me),
        ];
    }

    /** @return array<string, mixed> One ward, one week */
    public function duty(Centre $centre, StaffMember $me, ?string $ward, ?string $day): array
    {
        $country = Country::of($centre->country);
        $today = $country->today();
        $wards = Ward::query()->where('active', true)->orderBy('name')->get();
        $of = $wards->firstWhere('id', $ward) ?? $wards->first();
        $monday = ($day === null ? $today->copy() : Carbon::parse($day, $country->timezone))->startOfWeek();
        $days = array_map(fn (int $n): string => $monday->copy()->addDays($n)->toDateString(), range(0, 6));
        $team = StaffMember::query()->get()->toBase()->sortBy(fn (StaffMember $m): string => mb_strtolower($m->name));
        $names = $team->pluck('name', 'id');
        $duties = $of === null ? new Collection : WardDuty::query()->where('ward_id', $of->id)->whereNull('off_at')->whereIn('day', $days)->orderByDesc('leads')->orderBy('created_at')->orderBy('id')->get()->toBase();
        $away = DaysAway::query()->where('first_day', '<=', $monday->copy()->addDays(7)->toDateString())->where('last_day', '>=', $days[0])->get()->groupBy('staff_member_id');
        $needs = $of === null ? new Collection : WardNeed::query()->where('ward_id', $of->id)->pluck('many', 'shift_id');
        // A shift that was closed still shows who was in it.
        $shifts = array_values(array_filter($this->shifts(true), fn (array $s): bool => $s['active'] || $duties->contains('shift_id', $s['id'])));
        $missing = 0;
        $rows = [];

        foreach ($days as $d) {
            $parts = [];

            foreach ($shifts as $s) {
                $people = array_values($duties->where('day', $d)->where('shift_id', $s['id'])->map(fn (WardDuty $x): array => [
                    'id' => $x->id, 'name' => (string) ($names[$x->staff_member_id] ?? ''), 'leads' => $x->leads, 'mine' => $x->staff_member_id === $me->id, 'over' => $x->until_at->isPast(),
                    // The day off came after the plan.
                    'away' => ($away->get($x->staff_member_id) ?? new Collection)->contains(fn (DaysAway $a): bool => $a->first_day <= $d && $a->last_day >= $d),
                ])->all());
                $need = isset($needs[$s['id']]) ? (int) $needs[$s['id']] : null;
                $here = count(array_filter($people, fn (array $p): bool => ! $p['away']));
                $lack = $need === null || $d < $today->toDateString() ? 0 : max(0, $need - $here);
                $missing += $lack;
                $parts[] = ['shift' => $s['id'], 'people' => $people, 'need' => $need, 'missing' => $lack];
            }

            $rows[] = ['day' => $d, 'today' => $d === $today->toDateString(), 'past' => $d < $today->toDateString(), 'shifts' => $parts];
        }

        return [
            'ward' => $of === null ? null : ['id' => $of->id, 'name' => $of->name], 'wards' => array_values($wards->map(fn (Ward $w): array => ['id' => $w->id, 'name' => $w->name])->all()), 'shifts' => $shifts, 'days' => $rows, 'missing' => $missing,
            'before' => $monday->copy()->subWeek()->toDateString(), 'after' => $monday->copy()->addWeek()->toDateString(), 'can' => $this->can($me),
            'team' => $me->may(Ability::PlanWards) ? array_values($team->where('status', 'active')->map(fn (StaffMember $m): array => ['id' => $m->id, 'name' => $m->name])->all()) : [],
            'mine' => array_values(WardDuty::query()->where('staff_member_id', $me->id)->whereNull('off_at')->where('until_at', '>', now())->orderBy('from_at')->limit(5)->get()->map(fn (WardDuty $x): array => ['ward' => (string) $wards->firstWhere('id', $x->ward_id)?->name, 'from' => $this->time($x->from_at, $country), 'until' => $this->time($x->until_at, $country), 'leads' => $x->leads])->all()),
        ];
    }

    /** @return array<string, list<array{name: string, leads: bool}>> By ward */
    private function now(): array
    {
        $on = WardDuty::query()->whereNull('off_at')->where('from_at', '<=', now())->where('until_at', '>', now())->orderByDesc('leads')->orderBy('created_at')->orderBy('id')->get();
        $names = StaffMember::query()->whereKey($on->pluck('staff_member_id'))->pluck('name', 'id');

        return $on->groupBy('ward_id')->map(fn (Collection $d): array => array_values($d->map(fn (WardDuty $x): array => ['name' => (string) ($names[$x->staff_member_id] ?? ''), 'leads' => $x->leads])->all()))->all();
    }

    /** @return array{labels: list<string>, beds: list<int>, came: list<int>, went: list<int>} The last 14 days. Beds that were taken at noon, or now */
    private function days(Country $country): array
    {
        $days = array_map(fn (int $n): Carbon => $country->today()->subDays($n), range(13, 0));
        $times = BedTime::query()->where(fn ($q) => $q->whereNull('until_at')->orWhere('until_at', '>=', $days[0]))->get(['id', 'from_at', 'until_at']);
        $stays = Stay::query()->whereNotNull('in_at')->where(fn ($q) => $q->where('in_at', '>=', $days[0])->orWhere('ended_at', '>=', $days[0]))->get(['id', 'in_at', 'ended_at']);
        $on = fn (?Carbon $at, Carbon $day): bool => $at !== null && $at->copy()->setTimezone($country->timezone)->isSameDay($day);

        return [
            'labels' => array_map(fn (Carbon $d): string => $d->format('j M'), $days),
            'beds' => array_map(function (Carbon $d) use ($times): int {
                $at = min($d->copy()->addHours(12), now());

                return $times->filter(fn (BedTime $t): bool => $t->from_at <= $at && ($t->until_at === null || $t->until_at > $at))->count();
            }, $days),
            'came' => array_map(fn (Carbon $d): int => $stays->filter(fn (Stay $s): bool => $on($s->in_at, $d))->count(), $days), 'went' => array_map(fn (Carbon $d): int => $stays->filter(fn (Stay $s): bool => $on($s->ended_at, $d))->count(), $days),
        ];
    }

    /**
     * @param  Collection<array-key, mixed>  $wards
     * @return list<array{ward: string, beds: list<array{id: string, name: string}>}>
     */
    private function free(Collection $wards): array
    {
        $taken = BedTime::query()->whereNull('until_at')->pluck('bed_id')->all();
        $open = Ward::query()->where('active', true)->pluck('id')->all();

        return array_values(Bed::query()->where(['active' => true, 'state' => 'open'])->whereIn('ward_id', $open)->whereNotIn('id', $taken)->get()->sortBy(fn (Bed $b): string => $b->name, SORT_NATURAL)->groupBy(fn (Bed $b): string => (string) $wards[$b->ward_id])->sortKeys()
            ->map(fn (Collection $b, string $ward): array => ['ward' => $ward, 'beds' => array_values($b->map(fn (Bed $x): array => ['id' => $x->id, 'name' => $x->name])->all())])->all());
    }

    /** @return list<array{id: string, name: string, starts: string, ends: string, active: bool}> */
    private function shifts(bool $all = false): array
    {
        return array_values(WardShift::query()->when(! $all, fn ($q) => $q->where('active', true))->orderBy('starts')->orderBy('id')->get()->map(fn (WardShift $s): array => ['id' => $s->id, 'name' => $s->name, 'starts' => substr($s->starts, 0, 5), 'ends' => substr($s->ends, 0, 5), 'active' => $s->active])->all());
    }

    /** @return array<string, bool> */
    private function can(StaffMember $me): array
    {
        return ['setup' => $me->may(Ability::SetUpWards), 'names' => $me->may(Ability::SeeStays), 'ask' => $me->may(Ability::AskStay), 'give' => $me->may(Ability::GiveBeds), 'end' => $me->may(Ability::EndStays), 'clean' => $me->may(Ability::CleanBeds), 'plan' => $me->may(Ability::PlanWards), 'check' => $me->may(Ability::CheckOpenings), 'round' => $me->may(Ability::SeeRound), 'paper' => $me->may(Ability::UseWardPaper) || $me->may(Ability::SetWardPaper), 'cases' => $me->may(Ability::AskPermissions) || $me->may(Ability::CountStays)];
    }

    private function time(Carbon $at, Country $country): string
    {
        return $at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i');
    }
}
