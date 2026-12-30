<?php

declare(strict_types=1);

namespace App\WardPlan;

use App\Access\Ability;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\WardPilot\PilotPages;
use App\Wards\Ward;
use App\Wards\WardDuty;
use App\Wards\WardShift;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** The pages: all wards, one ward, and for HQ how far each hospital is. */
final readonly class WardPlanPages
{
    public function __construct(private WardStates $states, private WardPlanDesk $desk, private WardPlanRules $rules, private PilotPages $pilots) {}

    /** @return array<string, mixed> */
    public function all(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $today = $country->today();
        $rows = $this->states->all($today->toDateString());
        $names = $this->names();
        $wards = array_column($rows, 'name', 'id');

        return [
            'today' => $today->toDateString(), 'wards' => $rows, 'list' => WardStates::list(), 'line' => $this->line($rows, $today), 'questions' => $this->questions(null, $names, $country),
            'asked' => array_values(Champion::query()->where('staff_member_id', $me->id)->whereNull('off_at')->whereNull('agreed_at')->get()->toBase()->map(fn (Champion $c): array => ['id' => $c->id, 'ward' => $wards[$c->ward_id] ?? '', 'shift' => (string) WardShift::query()->whereKey($c->shift_id)->value('name')])->all()),
            'may' => ['run' => $me->may(Ability::RunPilot), 'answer' => $this->desk->helps($me)],
        ];
    }

    /** @return array<string, mixed> */
    public function one(string $id, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $today = $country->today()->toDateString();
        $ward = Ward::query()->where('active', true)->findOrFail($id);
        $row = array_find($this->states->all($today), fn (array $r): bool => $r['id'] === $ward->id) ?? abort(404);
        $names = $this->names();
        $ticks = ReadyTick::query()->where('ward_id', $ward->id)->orderBy('id')->get()->toBase()->keyBy('ready');
        $date = $this->desk->last($ward->id);
        $print = $this->states->print($ward->id);
        $run = $me->may(Ability::RunPilot);
        $champions = $this->states->champions([$ward->id]);
        $now = WardDuty::query()->where('ward_id', $ward->id)->whereNull('off_at')->where('from_at', '<=', now())->where('until_at', '>', now())->pluck('staff_member_id')->flip();
        $team = $run ? StaffMember::query()->where('status', 'active')->orderBy('id')->get()->toBase()->sortBy('name') : new Collection;
        $can = fn (Ability $as): array => array_values($team->filter(fn (StaffMember $m): bool => $m->may($as))->map(fn (StaffMember $m): array => ['id' => $m->id, 'name' => $m->name])->all());

        return [
            'today' => $today, 'ward' => $row, 'missing' => $row['state'] === 'live' ? [] : WardStates::missing($row, $today), 'print' => $print,
            'leads' => $date?->goes_on === null ? null : ['doctor' => (string) $names->get((string) $date->doctor_id), 'nurse' => (string) $names->get((string) $date->nurse_id), 'doctorId' => $date->doctor_id, 'nurseId' => $date->nurse_id],
            'ready' => array_map(function (array $l) use ($ticks, $names, $country): array {
                $t = $ticks->get($l['key']);

                return [...$l, 'done' => $t === null || ! $t->done ? null : ['by' => (string) $names->get($t->made_by), 'at' => $this->time($t->created_at, $country)]];
            }, WardStates::list()),
            'facts' => $this->pilots->facts($ward->id, $country),
            'shifts' => array_values(WardShift::query()->where('active', true)->orderBy('starts')->get()->toBase()->map(fn (WardShift $s): array => ['id' => $s->id, 'name' => $s->name, 'hours' => substr($s->starts, 0, 5).' to '.substr($s->ends, 0, 5),
                'people' => array_values($champions->where('shift_id', $s->id)->map(fn (Champion $c): array => ['id' => $c->id, 'name' => (string) $names->get($c->staff_member_id), 'yes' => $c->agreed_at !== null, 'mine' => $c->staff_member_id === $me->id, 'now' => $c->agreed_at !== null && $now->has($c->staff_member_id)])->all())])->all()),
            'signs' => array_values(PlanSign::query()->where('ward_id', $ward->id)->orderByDesc('id')->limit(6)->get()->toBase()->unique('kind')->map(fn (PlanSign $s): array => ['kind' => $s->kind, 'name' => $s->name, 'words' => $s->words, 'at' => $this->time($s->created_at, $country), 'old' => $s->print !== $print])->all()),
            'story' => $this->story($ward->id, $names, $country), 'questions' => $this->questions($ward->id, $names, $country),
            'team' => $can(Ability::ComparePilot), 'doctors' => $can(Ability::LeadPilotAsDoctor), 'nurses' => $can(Ability::LeadPilotAsNurse),
            'may' => ['run' => $run, 'answer' => $this->desk->helps($me), 'sign' => $row['state'] === 'live' ? null : match ($me->id) {
                $date?->doctor_id => 'doctor', $date?->nurse_id => 'nurse', default => null
            }],
        ];
    }

    /** @return array<string, mixed> */
    public function hq(): array
    {
        $rows = DB::table('ward_plan_sums as s')->join('centres as c', 'c.id', '=', 's.for_centre_id')->where('c.status', 'active')->orderBy('c.name')->limit(1000)->get(['c.id', 'c.name', 's.wards', 's.live', 's.pilot', 's.dated', 's.late', 's.back', 's.open', 's.next_on', 's.counted_at']);
        $old = now()->subHours($this->rules->number('staleHours'));

        return ['rows' => array_values($rows->map(fn (object $r): array => ['id' => $r->id, 'name' => $r->name, 'wards' => $r->wards, 'live' => $r->live, 'pilot' => $r->pilot, 'dated' => $r->dated, 'late' => $r->late, 'back' => $r->back, 'open' => $r->open, 'next' => $r->next_on, 'stale' => Carbon::parse((string) $r->counted_at)->lt($old)])->all())];
    }

    /**
     * How many wards work with it, week by week: what was, and what is planned.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array{labels: list<string>, wards: list<int>, now: int}
     */
    private function line(array $rows, Carbon $today): array
    {
        $moves = [];

        foreach (WardLife::query()->orderBy('id')->get() as $l) {
            $moves[] = [$l->created_at->copy()->setTimezone($today->getTimezone())->toDateString(), $l->live ? 1 : -1];
        }

        foreach ($rows as $r) {
            is_string($r['goes']) && $moves[] = [max($r['goes'], $today->toDateString()), 1];
        }

        if ($moves === []) {
            return ['labels' => [], 'wards' => [], 'now' => 0];
        }

        $first = Carbon::parse(min(min(array_column($moves, 0)), $today->toDateString()))->startOfWeek();
        $last = Carbon::parse(max(max(array_column($moves, 0)), $today->toDateString()))->startOfWeek();
        $most = $this->rules->number('weeks');
        $monday = Carbon::parse($today->toDateString())->startOfWeek();
        // A long time ago is cut off, never what comes.
        $first->diffInWeeks($last) >= $most && $first = $last->copy()->subWeeks($most - 1)->min($monday->copy());
        $labels = $wards = [];

        for ($w = $first->copy(); $w->lte($last); $w->addWeek()) {
            $end = $w->copy()->addDays(6)->toDateString();
            $labels[] = $w->format('j M');
            $wards[] = array_sum(array_map(fn (array $m): int => $m[0] <= $end ? $m[1] : 0, $moves));
        }

        return ['labels' => $labels, 'wards' => $wards, 'now' => (int) $first->diffInWeeks($monday)];
    }

    /**
     * @param  Collection<array-key, string>  $names
     * @return list<array<string, mixed>>
     */
    private function questions(?string $ward, Collection $names, Country $country): array
    {
        $wards = Ward::query()->pluck('name', 'id');
        // What waits comes first, then the newest answers. On a ward its own open ones, and the answers of all.
        $all = WardQuestion::query()->when($ward !== null, fn ($q) => $q->where(fn ($w) => $w->where('ward_id', $ward)->orWhereNotNull('answered_at')))->orderByRaw('answered_at is not null')->orderByRaw('case when answered_at is null then created_at end')->orderByDesc('answered_at')->orderBy('id')->limit($this->rules->number('questions'))->get();

        return array_values($all->map(fn (WardQuestion $q): array => ['id' => $q->id, 'ward' => (string) $wards->get($q->ward_id), 'words' => $q->words, 'by' => (string) $names->get($q->made_by), 'at' => $this->time($q->created_at, $country), 'answer' => $q->answered_at === null ? null : ['words' => (string) $q->answer, 'by' => (string) $names->get((string) $q->answered_by), 'at' => $this->time($q->answered_at, $country)]])->all());
    }

    /**
     * @param  Collection<array-key, string>  $names
     * @return list<array{kind: string, day: ?string, words: ?string, by: string, at: string}> The newest on top
     */
    private function story(string $ward, Collection $names, Country $country): array
    {
        $before = null;
        $rows = [];

        foreach (WardDate::query()->where('ward_id', $ward)->orderBy('id')->get() as $d) {
            $kind = match (true) {
                $d->goes_on === null => 'none', $before === null => 'date', $before === $d->goes_on => 'leads', default => 'moved'
            };
            $before = $d->goes_on;
            $rows[] = [[$d->created_at->getTimestampMs(), 0, $d->id], ['kind' => $kind, 'day' => $d->goes_on, 'words' => $d->why, 'by' => (string) $names->get($d->made_by), 'at' => $this->time($d->created_at, $country)]];
        }

        foreach (WardLife::query()->where('ward_id', $ward)->orderBy('id')->get() as $l) {
            $rows[] = [[$l->created_at->getTimestampMs(), 1, $l->id], ['kind' => $l->live ? 'live' : 'back', 'day' => null, 'words' => $l->why, 'by' => (string) $names->get($l->made_by), 'at' => $this->time($l->created_at, $country)]];
        }

        // Going back drops the day too. One line says it.
        usort($rows, fn (array $a, array $b): int => $b[0] <=> $a[0]);
        $lines = array_column($rows, 1);
        $backs = array_column(array_filter($lines, fn (array $r): bool => $r['kind'] === 'back'), 'words', 'at');

        return array_slice(array_values(array_filter($lines, fn (array $r): bool => $r['kind'] !== 'none' || ($backs[$r['at']] ?? null) !== $r['words'])), 0, 20);
    }

    /** @return Collection<array-key, string> */
    private function names(): Collection
    {
        return StaffMember::query()->pluck('name', 'id')->toBase();
    }

    private function time(Carbon $at, Country $country): string
    {
        return $at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i');
    }
}
