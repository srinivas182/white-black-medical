<?php

declare(strict_types=1);

namespace App\Rounds;

use App\Access\Ability;
use App\Booking\BookingSettings;
use App\Care\CareBook;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Patients\Patient;
use App\Specialists\PeopleCareRules;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Who goes where, what came of it, and the list that a phone keeps for one day. */
final readonly class RoundReport
{
    public function __construct(private PeopleCareRules $rules) {}

    /** For the menu. Whoever plans sees what needs the clinic, a health worker the own visits of today. */
    public function waiting(Centre $centre, StaffMember $me): int
    {
        return $me->may(Ability::PlanRounds) ? Round::query()->where('need', '<>', 'none')->whereNull('seen_at')->count()
            : Round::query()->where(['staff_member_id' => $me->id, 'state' => 'plan'])->where('day', '<=', Country::of($centre->country)->today()->toDateString())->count();
    }

    /** @return array<string, mixed> */
    public function board(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $today = $country->today()->toDateString();
        $all = $me->may(Ability::PlanRounds);
        $from = $country->today()->subDays(13);
        $rounds = Round::query()->with(['patient' => fn ($q) => $q->withoutGlobalScope('real'), 'lines'])->when(! $all, fn ($q) => $q->where('staff_member_id', $me->id))
            ->where(fn ($q) => $q->where('day', '>=', $from->toDateString())->orWhere('state', 'plan')->orWhere(fn ($n) => $n->where('need', '<>', 'none')->whereNull('seen_at')))->orderBy('day')->limit(500)->get();
        $names = StaffMember::query()->get()->keyBy('id');
        $rows = $rounds->map(function (Round $r) use ($names, $today, $all, $country): array {
            $last = $r->lines->last();

            return [
                'id' => $r->id, 'patientId' => $r->patient_id, 'patient' => $r->patient->name(), 'who' => (string) $names->get($r->staff_member_id)?->name, 'whoId' => $r->staff_member_id, 'day' => $r->day, 'state' => $r->state, 'need' => $r->need, 'seen' => $r->seen_at !== null, 'answer' => (string) $r->answer,
                'words' => $r->lines->map(fn (RoundLine $l): string => $l->body['words'])->filter()->implode(' / '), 'address' => $r->about['address'], 'why' => $r->about['why'], 'careful' => $r->about['careful'],
                'tasks' => array_map(fn (array $t): array => ['title' => $t['title'], 'done' => $last?->body['tasks'][$t['key']] ?? null], $r->about['tasks']), 'at' => $last?->at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i'), 'late' => $r->state === 'plan' && $r->day < $today, 'may' => $all,
            ];
        });
        $open = fn (array $r): bool => $r['need'] !== 'none' && ! $r['seen'];
        $rank = fn (array $r): int => $open($r) ? ($r['need'] === 'now' ? 0 : 1) : ($r['late'] ? 2 : ($r['state'] === 'plan' ? 3 : 4));
        $sorted = $rows->sort(fn (array $a, array $b): int => [$rank($a), $rank($a) === 4 ? $b['day'] : $a['day']] <=> [$rank($b), $rank($a) === 4 ? $a['day'] : $b['day']]);
        $days = collect(range(0, 13))->map(fn (int $i): string => $from->copy()->addDays($i)->toDateString());
        $done = $rows->where('state', 'done');

        return [
            'rows' => array_values($sorted->all()), 'may' => $all, 'today' => $today,
            'numbers' => ['need' => $rows->filter($open)->count(), 'today' => $rows->where('day', $today)->where('state', 'plan')->count(), 'done' => $done->where('day', '>=', $country->today()->subDays(6)->toDateString())->count(), 'late' => $rows->where('late', true)->count()],
            'days' => ['labels' => array_values($days->map(fn (string $d): string => Carbon::parse($d)->format('j M'))->all()), 'values' => array_values($days->map(fn (string $d): int => $done->where('day', $d)->count())->all())],
            // How many each one goes to next, so the work can be shared. No list of the best.
            'people' => array_values($rows->where('state', 'plan')->countBy('who')->sortKeys()->map(fn (int $n, string $name): array => ['name' => $name, 'value' => $n])->values()->all()),
            'team' => $all ? $this->walkers($names) : [],
        ];
    }

    /** @return array{today: string, last: string, team: list<array{id: string, name: string}>, address: string} For the page where a visit is planned */
    public function forPlan(Patient $patient, Country $country): array
    {
        $before = Round::query()->whereIn('patient_id', CareBook::files($patient))->latest()->first();

        return ['today' => $country->today()->toDateString(), 'last' => $country->today()->addDays((int) $this->rules->rounds['aheadDays'])->toDateString(), 'team' => $this->walkers(StaffMember::query()->get()), 'address' => $before?->about['address'] ?? ''];
    }

    /**
     * What the phone takes along. No diagnosis, no notes, no numbers of the file, and only for today.
     *
     * @return array<string, mixed>
     */
    public function pack(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $today = $country->today()->toDateString();
        $rounds = Round::query()->with(['patient' => fn ($q) => $q->withoutGlobalScope('real')])->where(['staff_member_id' => $me->id, 'state' => 'plan'])->where('day', '<=', $today)->orderBy('day')->orderBy('created_at')->limit(60)->get();
        // At the latest at midnight: tomorrow there is another list.
        $until = now()->addHours((int) $this->rules->rounds['keepHours'])->min($country->today()->addDay());

        return [
            'centre' => ['id' => $centre->id, 'name' => $centre->name, 'phone' => (string) BookingSettings::current()->phone], 'me' => $me->name, 'meId' => $me->id, 'day' => $today, 'until' => $until->toIso8601String(), 'emergency' => $country->emergency,
            'visits' => array_values($rounds->map(fn (Round $r): array => ['id' => $r->id, 'name' => $r->patient->name(), 'age' => (int) Carbon::parse($r->patient->birth_date)->age, 'phone' => $r->patient->phone, 'day' => $r->day, ...$r->about])->all()),
        ];
    }

    /** @return ?array{key: string, title: string, words: string, path: string} */
    public function card(Patient $patient, StaffMember $me): ?array
    {
        if (! $me->may(Ability::PlanRounds)) {
            return null;
        }

        $next = Round::query()->whereIn('patient_id', CareBook::files($patient))->where('state', 'plan')->orderBy('day')->first();

        return ['key' => 'rounds', 'title' => 'Home visit', 'words' => $next === null ? 'None planned' : 'Planned for '.Carbon::parse($next->day)->format('j M Y'), 'path' => "/centre/rounds/new/{$patient->id}"];
    }

    /**
     * @param  Collection<array-key, StaffMember>  $team
     * @return list<array{id: string, name: string}>
     */
    private function walkers(Collection $team): array
    {
        return array_values($team->filter(fn (StaffMember $m): bool => $m->status === 'active' && $m->may(Ability::GoRound))->sortBy(fn (StaffMember $m): string => (in_array('community-health-worker', $m->roles, true) ? '0' : '1').$m->name)->map(fn (StaffMember $m): array => ['id' => $m->id, 'name' => $m->name])->all());
    }
}
