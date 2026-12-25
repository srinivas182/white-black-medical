<?php

declare(strict_types=1);

namespace App\Ways;

use App\Access\Ability;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Diary\Visit;
use App\Diary\VisitState;
use App\Prices\Service;
use App\Queue\Place;
use App\Queue\Urgency;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Ways in the shape that screens need.
 *
 * @phpstan-import-type Stand from WayStates
 */
final readonly class WayReport
{
    private const int DAYS = 30;

    public function __construct(private WayRules $rules, private WayStates $states, private WayBook $book) {}

    /** @return array<string, mixed> Who is here now, and whose turn it is */
    public function board(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $ways = VisitWay::query()->with(['visit.patient', 'visit.person', 'visit.service', 'version'])->where('created_at', '>', now()->subDays($this->rules->number('boardDays')))
            ->whereHas('visit', fn ($q) => $q->whereIn('state', [VisitState::Arrived, VisitState::Inside, VisitState::Done]))->oldest()->limit(300)->get()->toBase();
        $all = $this->states->many($ways);
        $urgent = Place::query()->whereIn('visit_id', $ways->pluck('visit_id'))->where('urgency', '<>', Urgency::Normal->value)->pluck('visit_id')->flip();
        $last = WayMark::query()->whereIn('visit_id', $ways->pluck('visit_id'))->selectRaw('visit_id, max(created_at) as at')->groupBy('visit_id')->pluck('at', 'visit_id');
        $rows = [];

        foreach ($ways as $way) {
            $v = $way->visit;
            $next = WayStates::missing($all[$v->id], $this->rules->parts);

            if ($next === null) {
                continue;
            }

            $since = collect([$v->arrived_at, $v->inside_at, $v->done_at, isset($last[$v->id]) ? Carbon::parse((string) $last[$v->id]) : null])->filter()->sortByDesc(fn (Carbon $t): int => $t->getTimestamp())->first() ?? $way->created_at;
            $minutes = max(0, (int) $since->diffInMinutes(now()));
            $rows[] = [
                'visit' => $v->id, 'patient' => $v->patient->name(), 'service' => $v->service->name, 'person' => $v->person->name, 'state' => $v->state->value, 'next' => $next['title'], 'part' => $next['part'], 'who' => $this->rules->whoTitle($next['who']), 'mine' => $this->rules->mayDo($me, $next['who']),
                'minutes' => $minutes, 'limit' => $next['minutes'], 'late' => $next['minutes'] !== null && $minutes > $next['minutes'], 'urgent' => $urgent->has($v->id), 'done' => count(array_filter($all[$v->id], fn (array $s): bool => $s['state'] !== 'open')), 'of' => count($all[$v->id]),
                'today' => $v->starts_at->copy()->setTimezone($country->timezone)->isSameDay(now($country->timezone)),
            ];
        }

        usort($rows, fn (array $a, array $b): int => [$b['urgent'], $b['late'], $b['minutes']] <=> [$a['urgent'], $a['late'], $a['minutes']]);
        $manages = $me->may(Ability::PlanDiary);

        return ['rows' => $rows, 'mayBuild' => $manages, 'ways' => $manages ? $this->ways() : [], 'asked' => $me->isOwner() ? WayVersion::query()->where('state', 'asked')->count() : 0, 'numbers' => $manages ? $this->numbers($country) : null, 'any' => WayVersion::query()->where('state', 'live')->exists()];
    }

    /** @return array<string, mixed> */
    public function build(?Way $way, StaffMember $me): array
    {
        $versions = $way?->versions()->get();
        $people = StaffMember::query()->get()->keyBy('id');
        $open = $versions?->first(fn (WayVersion $v): bool => $v->isOpen());
        $shown = $open ?? $versions?->first();

        return [
            'way' => $way === null ? null : [
                'id' => $way->id, 'name' => $way->name, 'state' => $open?->state, 'answer' => $open?->answer, 'live' => $versions->contains('state', 'live'), 'services' => $shown->services ?? [], 'steps' => $shown->steps ?? [], 'number' => $shown->number ?? 1,
                'by' => $shown === null ? null : $people->get($shown->made_by)?->name,
                'versions' => $versions->reject(fn (WayVersion $v): bool => $v->isOpen())->map(fn (WayVersion $v): array => ['id' => $v->id, 'number' => $v->number, 'live' => $v->state === 'live', 'steps' => count($v->steps), 'by' => $people->get((string) $v->agreed_by)->name ?? '', 'from' => $v->began_at?->toDateString(), 'until' => $v->ended_at?->toDateString()])->values()->all(),
            ],
            'services' => Service::query()->where('offered', true)->where('kind', '<>', 'video')->orderBy('name')->get()->map(fn (Service $s): array => ['id' => $s->id, 'name' => $s->name])->values()->all(),
            'owner' => $me->isOwner(),
        ];
    }

    /** @return ?array{next: ?string, who: ?string, done: int, of: int} One line for the page of the visit */
    public function short(Visit $visit, Centre $centre): ?array
    {
        $way = $this->book->of($visit, $centre);

        if ($way === null) {
            return null;
        }

        $stands = $this->states->one($way);
        $next = WayStates::missing($stands, $this->rules->parts);

        return ['next' => $next['title'] ?? null, 'who' => $next === null ? null : $this->rules->whoTitle($next['who']), 'done' => count(array_filter($stands, fn (array $s): bool => $s['state'] !== 'open')), 'of' => count($stands)];
    }

    /** @return ?array<string, mixed> The way of one visit, or null when it has none */
    public function visit(Visit $visit, Centre $centre, StaffMember $me): ?array
    {
        $way = $this->book->of($visit, $centre);

        if ($way === null) {
            return null;
        }

        $v = $way->visit;
        $country = Country::of($centre->country);
        $stands = $this->states->one($way);
        $urgent = WayStates::isUrgent($v);
        $next = WayStates::next($stands);
        $here = in_array($v->state, [VisitState::Arrived, VisitState::Inside, VisitState::Done], true);
        $care = $me->may(Ability::GiveCare);
        $years = (int) Carbon::parse($v->patient->birth_date)->diffInYears($country->today());

        return [
            'name' => $way->version->way->name, 'number' => $way->version->number, 'patient' => $v->patient->name(), 'patientId' => $v->patient_id, 'unchecked' => $v->patient->unchecked, 'state' => $v->state->value, 'here' => $here, 'urgent' => $urgent,
            'child' => $years < $this->rules->number('adult'), 'maySign' => $years >= $this->rules->number('signAge'),
            'next' => $next['id'] ?? null, 'minutes' => (int) WayStates::since($v)->diffInMinutes(now()), 'finished' => WayStates::missing($stands, $this->rules->parts) === null,
            'place' => collect($way->version->steps)->contains(fn (array $s): bool => $s['place']),
            'goes' => $v->state === VisitState::Arrived ? 'inside' : ($v->state === VisitState::Inside ? 'done' : null),
            'waits' => $urgent ? null : (WayStates::missing($stands, $v->state === VisitState::Arrived ? ['before'] : ['before', 'with'])['title'] ?? null),
            'steps' => array_map(fn (array $s): array => $this->line($s, $me, $care, $country), $stands),
        ];
    }

    /**
     * @param  Stand  $s
     * @return array<string, mixed>
     */
    private function line(array $s, StaffMember $me, bool $care, Country $country): array
    {
        $step = $s['step'];
        $mark = $s['mark'];
        $ready = $step['key'] === null ? null : $this->rules->ready[$step['key']];
        // What somebody cannot get, or signed for, is for the people who give care.
        $reads = $care || $step['who'] !== 'care';
        $proof = $mark?->proof;

        return [
            ...$step, 'state' => $s['state'], 'locked' => $this->rules->isLocked($step['key']), 'proof' => $ready['proof'] ?? null, 'answers' => (object) ($ready['answers'] ?? []), 'wordsFor' => $ready['words'] ?? null, 'asks' => $ready['asks'] ?? null,
            'whoTitle' => $this->rules->whoTitle($step['who']), 'mine' => $this->rules->mayDo($me, $step['who']), 'maySkip' => $this->rules->mayDo($me, $step['who']) && ($care || ! $this->rules->isLocked($step['key'])),
            'mark' => $mark === null ? null : [
                'by' => $mark->person->name, 'at' => $mark->created_at->copy()->setTimezone($country->timezone)->format('j M, H:i'), 'answer' => $mark->answer === null ? null : ($reads ? $ready['answers'][$mark->answer] ?? null : null), 'words' => $reads ? $mark->words : null,
                'mayBack' => $mark->staff_member_id === $me->id || $me->may(Ability::PlanDiary),
                'signature' => $reads && $proof?->signature !== null ? $proof->signature : null, 'photo' => $reads && $proof !== null && $proof->photo ? $mark->id : null, 'witness' => $reads ? $proof?->witness : null, 'spot' => $proof?->spot !== null,
            ],
        ];
    }

    /** @return list<array<string, mixed>> */
    private function ways(): array
    {
        $names = Service::query()->pluck('name', 'id');

        return array_values(Way::query()->with('versions')->orderBy('name')->get()->map(function (Way $w) use ($names): array {
            $live = $w->versions->firstWhere('state', 'live');
            $open = $w->versions->first(fn (WayVersion $v): bool => $v->isOpen());
            $shown = $live ?? $open ?? $w->versions->first();

            return ['id' => $w->id, 'name' => $w->name, 'live' => $live !== null, 'open' => $open?->state, 'steps' => count($shown->steps ?? []), 'for' => ($shown->services ?? []) === [] ? 'All other visits' : implode(', ', array_filter(array_map(fn (string $id): ?string => $names[$id] ?? null, $shown->services ?? [])))];
        })->all());
    }

    /** @return array<string, mixed> The last 30 days. About steps, never about one person of the team */
    private function numbers(Country $country): array
    {
        $since = now()->subDays(self::DAYS);
        $titles = WayVersion::query()->whereIn('state', ['live', 'old'])->orderBy('number')->get()->flatMap(fn (WayVersion $v): array => array_column($v->steps, 'title', 'id'));
        $rows = DB::table('way_marks')->where('created_at', '>=', $since)->where('kind', '<>', 'back')->selectRaw("step, count(*) as n, count(*) filter (where kind = 'skipped') as skipped, percentile_cont(0.5) within group (order by took) as middle")->groupBy('step')->get();
        $visits = VisitWay::query()->join('visits', fn ($j) => $j->on('visits.id', '=', 'visit_ways.visit_id'))->where('visit_ways.created_at', '>=', $since)->whereNotNull('visits.done_at')->whereNotNull('visits.arrived_at')
            ->selectRaw('count(*) as n, percentile_cont(0.5) within group (order by extract(epoch from visits.done_at - visits.arrived_at) / 60) as middle')->toBase()->first();
        $locked = $rows->filter(fn (object $r): bool => $this->rules->isLocked($r->step))->sum('skipped');

        return [
            'visits' => (int) ($visits->n ?? 0), 'middle' => isset($visits->middle) ? (int) round((float) $visits->middle) : null, 'skipped' => (int) $rows->sum('skipped'), 'safety' => (int) $locked,
            'slow' => array_values($rows->filter(fn (object $r): bool => isset($titles[$r->step]))->sortByDesc('middle')->take(8)->map(fn (object $r): array => ['name' => $titles[$r->step], 'value' => (int) round((float) $r->middle), 'note' => "{$r->n} times"])->all()),
            'left' => array_values($rows->filter(fn (object $r): bool => $r->skipped > 0 && isset($titles[$r->step]))->sortByDesc('skipped')->take(8)->map(fn (object $r): array => ['name' => $titles[$r->step], 'value' => (int) $r->skipped])->all()),
            'days' => $this->days($country),
        ];
    }

    /** @return array{labels: list<string>, values: list<int>} */
    private function days(Country $country): array
    {
        $first = $country->today()->copy()->subDays(13);
        $found = VisitWay::query()->toBase()->where('created_at', '>=', $first)->selectRaw('(created_at at time zone ?)::date as day, count(*) as n', [$country->timezone])->groupBy('day')->pluck('n', 'day');
        $days = array_map(fn (int $i): Carbon => $first->copy()->addDays($i), range(0, 13));

        return ['labels' => array_map(fn (Carbon $d): string => $d->format('j M'), $days), 'values' => array_map(fn (Carbon $d): int => (int) ($found[$d->toDateString()] ?? 0), $days)];
    }
}
