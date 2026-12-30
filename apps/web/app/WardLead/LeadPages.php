<?php

declare(strict_types=1);

namespace App\WardLead;

use App\Access\Ability;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Diary\DaysAway;
use App\HospitalDay\PatientNeed;
use App\Specialists\SpecialistBook;
use App\Wards\AllergyWords;
use App\Wards\DutyDesk;
use App\Wards\ShiftPages;
use App\Wards\Stay;
use App\Wards\Ward;
use App\Wards\WardDuty;
use App\Wards\WardGate;
use App\Wards\WardNeed;
use App\Wards\WardShift;
use App\Wards\WardTask;
use App\WardStock\CupboardDesk;
use App\WardStock\CupboardPages;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The ward at one look: staff against need, risks by bed, supplies. Nurses are never compared or rated.
 *
 * @phpstan-import-type Level from LeadRule
 */
final readonly class LeadPages
{
    public function __construct(private LeadLimits $limits, private ShiftPages $shift, private WardGate $gate, private SpecialistBook $people, private CupboardPages $cupboards, private CupboardDesk $cupboardDesk) {}

    /** @return array<string, mixed> */
    public function board(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        ['stays' => $here, 'elsewhere' => $elsewhere] = $this->shift->here($centre, $me);
        $care = LeadRule::care();
        $people = $this->rows($here, $care, $country);
        $lead = $me->may(Ability::LeadWards);
        $wards = Ward::query()->where('active', true)->orderBy('name')->get()->toBase()->filter(fn (Ward $w): bool => $this->gate->shows($centre, $me, $w->id))->values();

        return [
            'at' => now()->setTimezone($country->timezone)->format('H:i'), 'elsewhere' => $elsewhere, 'wards' => array_values($wards->map(fn (Ward $w): array => ['id' => $w->id, 'name' => $w->name])->all()),
            'levels' => $care === null ? null : array_map(fn (array $l): array => ['key' => $l['key'], 'name' => $l['name']], $care->body['levels'] ?? []), 'risks' => LeadRule::query()->where('kind', 'risk')->whereNotNull('signed_at')->whereNull('off_at')->count(),
            'people' => $people, 'shifts' => $this->shifts($wards, $people, $care, $country, $lead), 'week' => (object) $this->week($wards, $country), 'supplies' => $me->may(Ability::SeeCupboards) && $this->cupboardDesk->on($centre) ? $this->supplies($centre, $me) : null,
            'can' => ['lead' => $lead, 'grade' => $me->may(Ability::GradeCare), 'rules' => $me->may(Ability::WriteLeadRules) || $me->may(Ability::SignLeadRules), 'report' => $me->may(Ability::ReportIncident)],
        ];
    }

    /** @return array<string, mixed> One shift: whom somebody can ask. By name, never by who said yes most often */
    public function ask(string $ward, string $shift, string $day, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $w = Ward::query()->where('active', true)->findOrFail($ward);
        abort_unless($this->gate->shows($centre, $me, $w->id), 404);
        $s = WardShift::query()->where('active', true)->findOrFail($shift);
        [$from, $until] = DutyDesk::hours($s, $day, $country);
        abort_if($until->isPast() || $from->gt(now()->addDays($this->limits->number('weekDays'))), 404);
        $first = $from->copy()->setTimezone($country->timezone)->toDateString();
        $last = $until->copy()->setTimezone($country->timezone)->toDateString();
        $duties = WardDuty::query()->whereNull('off_at')->where('until_at', '>', $from->copy()->subDays(8))->where('from_at', '<', $until->copy()->addDays(8))->orderBy('from_at')->get()->toBase();
        // Who is away is only left out. That somebody is away, and why, is not said here.
        $out = $duties->filter(fn (WardDuty $d): bool => $d->from_at < $until && $d->until_at > $from)->pluck('staff_member_id')->merge(DaysAway::query()->where('first_day', '<=', $last)->where('last_day', '>=', $first)->pluck('staff_member_id'))->flip();
        $said = LeadLine::query()->where(['ward_id' => $w->id, 'shift_id' => $s->id])->where('day', $day)->whereIn('kind', ['asked', 'yes', 'no'])->orderBy('id')->get()->toBase()->keyBy('staff_id');
        $roles = LeadRule::care()?->body['roles'] ?? null;
        $monday = Carbon::parse($day, $country->timezone)->startOfWeek();
        $shown = $this->limits->number('restShown');
        $team = StaffMember::query()->where('status', 'active')->get()->toBase()->filter(fn (StaffMember $m): bool => ! $out->has($m->id) && self::nurse($m, $roles))->sortBy(fn (StaffMember $m): string => mb_strtolower($m->name))->values();

        return [
            'ward' => ['id' => $w->id, 'name' => $w->name], 'shift' => ['id' => $s->id, 'name' => $s->name], 'day' => $day, 'from' => $this->time($from, $country), 'until' => $this->time($until, $country),
            'team' => array_values($team->map(function (StaffMember $m) use ($duties, $from, $until, $said, $country, $monday, $shown): array {
                $mine = $duties->where('staff_member_id', $m->id);
                $before = $mine->filter(fn (WardDuty $d): bool => $d->until_at <= $from)->max('until_at');
                $after = $mine->filter(fn (WardDuty $d): bool => $d->from_at >= $until)->min('from_at');
                $line = $said->get($m->id);
                $rest = [$before === null ? null : (int) Carbon::parse($before)->diffInHours($from), $after === null ? null : (int) $until->diffInHours(Carbon::parse($after))];

                return ['id' => $m->id, 'name' => $m->name, 'phone' => $m->phone, 'before' => $rest[0] !== null && $rest[0] < $shown ? $rest[0] : null, 'after' => $rest[1] !== null && $rest[1] < $shown ? $rest[1] : null,
                    'week' => (int) round($mine->filter(fn (WardDuty $d): bool => $d->from_at >= $monday && $d->from_at < $monday->copy()->addWeek())->sum(fn (WardDuty $d): float => $d->from_at->diffInHours($d->until_at))),
                    'said' => $line === null ? null : ['kind' => $line->kind, 'at' => $this->time($line->created_at, $country)]];
            })->all()),
        ];
    }

    /** @return array<string, mixed> One patient: how much care, which risks, and what the hospital says to do */
    public function stay(string $id, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $stay = Stay::query()->with(['patient' => fn ($q) => $q->withoutGlobalScope('real')])->findOrFail($id);
        abort_unless($this->gate->shut($centre, $me, 'stay', $stay->id) === null, 404);
        $this->people->read('lead', $stay->patient, $me);
        $care = LeadRule::care();
        $place = $this->shift->here($centre, $me, true)['stays']->first(fn (array $s): bool => $s['stay']->id === $stay->id);
        $marks = StayMark::query()->where('stay_id', $stay->id)->orderByDesc('id')->get()->toBase();
        $rules = LeadRule::query()->whereIn('id', $marks->pluck('rule_id')->unique())->get()->keyBy('id');
        $names = StaffMember::query()->pluck('name', 'id');
        $row = $this->rows(new Collection([['stay' => $stay, 'place' => $place['place'] ?? null, 'ward' => $place['ward'] ?? '', 'wardId' => $place['wardId'] ?? null]]), $care, $country)[0];
        $open = array_column($row['risks'], 'root');

        return [
            'open' => $stay->state === 'in', 'patient' => $this->people->who($stay->patient), 'row' => $row, 'levels' => $care === null ? null : array_map(fn (array $l): array => ['key' => $l['key'], 'name' => $l['name'], 'words' => $l['words']], $care->body['levels'] ?? []),
            'known' => array_values(LeadRule::query()->where('kind', 'risk')->whereNotNull('signed_at')->whereNull('off_at')->get()->sortBy(fn (LeadRule $r): string => mb_strtolower((string) ($r->body['name'] ?? '')))->reject(fn (LeadRule $r): bool => in_array($r->root_id, $open, true))->map(fn (LeadRule $r): array => ['root' => $r->root_id, 'name' => (string) ($r->body['name'] ?? ''), 'todo' => $r->body['todo'] ?? []])->all()),
            'steps' => array_values($marks->take(60)->map(fn (StayMark $m): array => ['id' => $m->id, 'kind' => $m->kind, 'what' => $m->kind === 'level' ? self::levelName($rules->get($m->rule_id), (string) $m->level) : (string) ($rules->get($m->rule_id)?->body['name'] ?? ''), 'words' => $m->words, 'by' => (string) $names->get($m->made_by), 'at' => $this->time($m->created_at, $country)])->all()),
            'can' => ['grade' => $me->may(Ability::GradeCare)],
        ];
    }

    /** @return array<string, mixed> */
    public function rules(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $names = StaffMember::query()->pluck('name', 'id');

        return [
            'me' => $me->id, 'can' => ['write' => $me->may(Ability::WriteLeadRules), 'sign' => $me->may(Ability::SignLeadRules)], 'shifts' => array_values(WardShift::query()->where('active', true)->orderBy('starts')->orderBy('id')->get()->map(fn (WardShift $s): array => ['id' => $s->id, 'name' => $s->name])->all()),
            'most' => ['levels' => $this->limits->number('mostLevels'), 'todo' => $this->limits->number('mostTodo'), 'per' => $this->limits->number('mostPer'), 'again' => $this->limits->number('mostAgain')],
            'rules' => array_values(LeadRule::query()->whereNull('off_at')->orderByRaw('signed_at is null desc')->orderBy('created_at')->orderBy('id')->get()->map(fn (LeadRule $r): array => ['id' => $r->id, 'kind' => $r->kind, 'root' => $r->root_id, 'body' => $r->body, 'by' => (string) $names->get($r->made_by), 'byId' => $r->made_by, 'at' => $this->time($r->created_at, $country), 'signed' => $r->signed_at === null ? null : ['by' => (string) $names->get((string) $r->signed_by), 'at' => $this->time($r->signed_at, $country)]])->all()),
        ];
    }

    /** @param  ?list<string>  $roles  Which the hospital counts as nurses. Null: everybody who nurses and is no doctor */
    public static function nurse(StaffMember $m, ?array $roles): bool
    {
        return $roles === null ? $m->may(Ability::NurseWards) && ! $m->may(Ability::RoundWards) : array_intersect($roles, $m->roles) !== [];
    }

    /**
     * @param  Collection<int, array{stay: Stay, place: ?string, ward: string, wardId: ?string}>  $here
     * @return list<array<string, mixed>>
     */
    private function rows(Collection $here, ?LeadRule $care, Country $country): array
    {
        $ids = array_values($here->pluck('stay.id')->map(strval(...))->all());
        $marks = StayMark::query()->whereIn('stay_id', $ids)->orderBy('id')->get()->toBase()->groupBy('stay_id');
        $live = LeadRule::query()->where('kind', 'risk')->whereNotNull('signed_at')->whereNull('off_at')->get()->keyBy('root_id');
        $old = LeadRule::query()->whereIn('id', $marks->flatten()->pluck('rule_id')->unique())->get()->keyBy('id');
        $names = StaffMember::query()->pluck('name', 'id');
        /** @var Collection<int, Stay> $stays */
        $stays = $here->pluck('stay');
        $allergies = AllergyWords::of($stays, $country);
        $scores = $this->shift->last($stays->all(), $country);
        $late = WardTask::query()->whereIn('stay_id', $ids)->whereNull('done_at')->whereNull('off_at')->where('due_at', '<', now())->get(['id', 'stay_id'])->countBy('stay_id');
        $wishes = PatientNeed::query()->whereIn('stay_id', $ids)->whereNull('done_at')->get(['id', 'stay_id'])->countBy('stay_id');
        $levels = array_column($care->body['levels'] ?? [], 'name', 'key');

        return array_values($here->map(function (array $s) use ($marks, $live, $old, $names, $allergies, $scores, $late, $wishes, $levels, $care, $country): array {
            $id = $s['stay']->id;
            $mine = $marks->get($id) ?? new Collection;
            $level = $mine->where('kind', 'level')->last();
            $level = $level !== null && isset($levels[$level->level]) ? $level : null;
            $risks = [];

            foreach ($mine->where('kind', '<>', 'level')->groupBy('root_id') as $root => $of) {
                $last = $of->last();

                if ($last === null || $last->kind === 'off') {
                    continue;
                }

                $body = ($live->get((string) $root) ?? $old->get($last->rule_id))->body ?? ['again' => null];
                $due = $body['again'] === null ? null : $last->created_at->copy()->addHours($body['again']);
                $risks[] = ['root' => (string) $root, 'name' => (string) ($body['name'] ?? ''), 'todo' => $body['todo'] ?? [], 'words' => (string) $last->words, 'by' => (string) $names->get($last->made_by), 'at' => $this->time($last->created_at, $country), 'due' => $due === null ? null : $this->time($due, $country), 'late' => $due !== null && $due->isPast()];
            }

            usort($risks, fn (array $a, array $b): int => [$b['late'], mb_strtolower($a['name'])] <=> [$a['late'], mb_strtolower($b['name'])]);
            $score = $scores[$id] ?? null;
            $again = $care?->body['again'];

            return [
                'id' => $id, 'name' => $s['stay']->patient->name(), 'place' => $s['place'], 'ward' => $s['ward'], 'wardId' => $s['wardId'],
                'level' => $level === null ? null : ['key' => (string) $level->level, 'name' => $levels[$level->level], 'by' => (string) $names->get($level->made_by), 'at' => $this->time($level->created_at, $country), 'old' => $again !== null && $level->created_at->copy()->addHours($again)->isPast()],
                // What stands somewhere else already. Nobody has to write it twice.
                'risks' => $risks, 'allergies' => array_column($allergies[$id] ?? [], 'words'), 'score' => $score === null ? null : ['total' => $score['total'], 'call' => $score['high'], 'at' => $score['at']], 'late' => (int) ($late[$id] ?? 0), 'wishes' => (int) ($wishes[$id] ?? 0), 'may' => $s['stay']->ready_at !== null,
            ];
        })->all());
    }

    /**
     * What runs now and what comes in the next hours.
     *
     * @param  Collection<int, Ward>  $wards
     * @param  list<array<string, mixed>>  $people
     * @return list<array<string, mixed>>
     */
    private function shifts(Collection $wards, array $people, ?LeadRule $care, Country $country, bool $lead): array
    {
        $end = now()->addHours($this->limits->number('aheadHours'));
        $slots = [];

        foreach (WardShift::query()->where('active', true)->get() as $s) {
            foreach (range(-1, 3) as $n) {
                $day = $country->today()->addDays($n)->toDateString();
                [$from, $until] = DutyDesk::hours($s, $day, $country);
                $until->isFuture() && $from->lt($end) && $slots[] = ['shift' => $s, 'day' => $day, 'from' => $from, 'until' => $until];
            }
        }

        usort($slots, fn (array $a, array $b): int => [$a['from']->getTimestamp(), $a['shift']->id] <=> [$b['from']->getTimestamp(), $b['shift']->id]);
        $days = array_values(array_unique(array_column($slots, 'day')));
        $duties = WardDuty::query()->whereNull('off_at')->whereIn('day', $days)->orderByDesc('leads')->orderBy('created_at')->orderBy('id')->get()->toBase();
        $lines = LeadLine::query()->whereIn('day', $days)->orderBy('id')->get()->toBase()->groupBy(fn (LeadLine $l): string => "{$l->ward_id}/{$l->shift_id}/{$l->day}");
        $staff = StaffMember::query()->get()->keyBy('id');
        $away = DaysAway::query()->where('last_day', '>=', min([...$days, '9999-12-31']))->get()->toBase()->groupBy('staff_member_id');
        $needs = WardNeed::query()->get()->keyBy(fn (WardNeed $n): string => "{$n->ward_id}/{$n->shift_id}");
        $per = array_column($care->body['levels'] ?? [], 'per', 'key');
        $roles = $care->body['roles'] ?? null;
        $out = [];

        foreach ($wards as $w) {
            $mine = array_filter($people, fn (array $p): bool => $p['wardId'] === $w->id);
            $known = array_count_values(array_map(fn (array $p): string => $p['level']['key'], array_filter($mine, fn (array $p): bool => $p['level'] !== null)));

            foreach ($slots as $slot) {
                [$s, $day] = [$slot['shift'], $slot['day']];
                $said = $lines->get("{$w->id}/{$s->id}/{$day}") ?? new Collection;
                $who = array_values($duties->where('ward_id', $w->id)->where('shift_id', $s->id)->where('day', $day)->map(fn (WardDuty $d): array => ['id' => $d->id, 'name' => (string) $staff->get($d->staff_member_id)?->name, 'leads' => $d->leads, 'counts' => ($m = $staff->get($d->staff_member_id)) !== null && self::nurse($m, $roles),
                    // A day off that came after the plan, or somebody has written that this person is not here. Both look the same.
                    'absent' => ($said->whereIn('kind', ['absent', 'here'])->where('staff_id', $d->staff_member_id)->last()?->kind === 'absent') || ($away->get($d->staff_member_id) ?? new Collection)->contains(fn (DaysAway $a): bool => $a->first_day <= $day && $a->last_day >= $day)])->all());
                $always = $needs->get("{$w->id}/{$s->id}")?->many;
                $byPeople = $care === null ? null : Need::of($known, $per, $s->id);
                $need = Need::larger($always, $byPeople);
                $there = count(array_filter($who, fn (array $p): bool => $p['counts'] && ! $p['absent']));
                $out[] = ['ward' => $w->id, 'shift' => $s->id, 'name' => $s->name, 'day' => $day, 'from' => $this->time($slot['from'], $country), 'until' => $this->time($slot['until'], $country), 'now' => $slot['from']->isPast(), 'always' => $always, 'byPeople' => $byPeople, 'need' => $need, 'there' => $there, 'missing' => $need === null ? 0 : max(0, $need - $there), 'spare' => $need === null ? 0 : max(0, $there - $need),
                    'people' => count($mine), 'unknown' => count($mine) - array_sum($known), 'who' => $who, 'asked' => $lead ? $said->whereIn('kind', ['asked', 'yes', 'no'])->pluck('staff_id')->unique()->count() : 0,
                    'notes' => $lead ? array_values($said->where('kind', 'note')->map(fn (LeadLine $l): array => ['id' => $l->id, 'words' => (string) $l->words, 'by' => (string) $staff->get($l->made_by)?->name, 'at' => $this->time($l->created_at, $country)])->all()) : []];
            }
        }

        return $out;
    }

    /**
     * The next days, with the number that a ward always needs. How many people lie here next week nobody knows.
     *
     * @param  Collection<int, Ward>  $wards
     * @return array<string, array{labels: list<string>, there: list<int>, missing: list<int>}>
     */
    private function week(Collection $wards, Country $country): array
    {
        $days = array_map(fn (int $n): Carbon => $country->today()->addDays($n), range(0, $this->limits->number('weekDays') - 1));
        $shifts = WardShift::query()->where('active', true)->pluck('id')->map(strval(...))->all();
        $needs = WardNeed::query()->whereIn('shift_id', $shifts)->get()->toBase();
        $duties = WardDuty::query()->whereNull('off_at')->whereIn('day', array_map(fn (Carbon $d): string => $d->toDateString(), $days))->get()->toBase();
        $away = DaysAway::query()->where('last_day', '>=', $days[0]->toDateString())->get()->toBase()->groupBy('staff_member_id');
        $roles = LeadRule::care()?->body['roles'] ?? null;
        $nurses = StaffMember::query()->get()->filter(fn (StaffMember $m): bool => self::nurse($m, $roles))->pluck('id')->flip();
        $out = [];

        foreach ($wards as $w) {
            $row = ['labels' => array_map(fn (Carbon $d): string => $d->format('D j'), $days), 'there' => [], 'missing' => []];

            foreach ($days as $d) {
                $day = $d->toDateString();
                $here = $duties->where('ward_id', $w->id)->where('day', $day)->filter(fn (WardDuty $x): bool => $nurses->has($x->staff_member_id) && ! ($away->get($x->staff_member_id) ?? new Collection)->contains(fn (DaysAway $a): bool => $a->first_day <= $day && $a->last_day >= $day));
                $row['there'][] = $here->count();
                $row['missing'][] = (int) $needs->where('ward_id', $w->id)->sum(fn (WardNeed $n): int => max(0, $n->many - $here->where('shift_id', $n->shift_id)->count()));
            }

            $out[$w->id] = $row;
        }

        return $out;
    }

    /** @return list<array<string, mixed>> Cupboards with something to do. The numbers for "low" are those of the hospital */
    private function supplies(Centre $centre, StaffMember $me): array
    {
        /** @var list<array<string, mixed>> $all */
        $all = $this->cupboards->board($centre, $me)['cupboards'];

        return array_map(fn (array $c): array => ['id' => $c['id'], 'name' => $c['name'], 'ward' => $c['ward'], 'low' => array_map(fn (array $i): array => ['name' => $i['name'], 'left' => $i['left'], 'least' => $i['least'], 'unit' => $i['unit'], 'coming' => $i['coming']], $c['low']), 'soon' => $c['soon'], 'bad' => $c['bad'], 'coming' => $c['coming']], $all);
    }

    private static function levelName(?LeadRule $rule, string $key): string
    {
        return (string) (array_column($rule->body['levels'] ?? [], 'name', 'key')[$key] ?? '');
    }

    private function time(Carbon $at, Country $country): string
    {
        return $at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i');
    }
}
