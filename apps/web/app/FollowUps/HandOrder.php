<?php

declare(strict_types=1);

namespace App\FollowUps;

use App\Access\Ability;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Diary\DaysAway;
use App\Inbox\StandIns;
use App\Staff\StaffLeave;
use Illuminate\Support\Collection;

/** Who is asked about something that cannot wait, one after the other. The same for the laboratory and for pictures. */
final readonly class HandOrder
{
    public function __construct(private StandIns $stands) {}

    /**
     * @param  list<string>  $had  Who had it already, the first one first
     * @param  list<Ability>  $may
     * @return ?array{who: StaffMember, why: string}
     */
    public function next(string $askedBy, Country $country, array $had, array $may): ?array
    {
        $line = $this->line($askedBy, $country, $may);
        $next = $line->first(fn (array $x): bool => ! in_array($x['who']->id, $had, true));

        if ($next === null) {
            // Everybody has been asked once. From the start again, whoever waited longest first.
            $next = $line->sortBy(fn (array $x): int => (int) array_search($x['who']->id, array_reverse($had), true) * -1)->first();
            $next === null || $next['why'] = 'again';
        }

        return $next;
    }

    /**
     * Everybody who can be asked, in this order. Without anybody who is here: the same people although they are away, then who leads the centre.
     *
     * @param  list<Ability>  $may  One of them is enough
     * @return Collection<int, array{who: StaffMember, why: string}>
     */
    public function line(string $askedBy, Country $country, array $may): Collection
    {
        $all = StaffMember::query()->where('status', 'active')->get()->keyBy('id');
        // What somebody wrote down for results goes before the stand-in of the days off.
        $cover = $this->stands->today($country)[$askedBy] ?? StaffLeave::query()->where(['staff_member_id' => $askedBy, 'state' => 'yes'])->where('first_day', '<=', $country->today()->toDateString())->where('last_day', '>=', $country->today()->toDateString())->value('cover_id');
        $doctors = $all->filter(fn (StaffMember $m): bool => $m->may(Ability::ShowResults))->sortBy('name');
        $line = collect([['who' => $all->get($askedBy), 'why' => 'asked'], ['who' => $all->get((string) $cover), 'why' => 'cover'], ...array_map(fn (string $id): array => ['who' => $doctors->get($id), 'why' => 'duty'], $this->duty()), ...$doctors->values()->map(fn (StaffMember $m): array => ['who' => $m, 'why' => 'next'])->all()])
            ->filter(fn (array $x): bool => $x['who'] instanceof StaffMember && collect($may)->contains(fn (Ability $a): bool => $x['who']->may($a)))->unique(fn (array $x): string => $x['who']->id)->values();
        $away = $this->away($country);
        $here = $line->reject(fn (array $x): bool => in_array($x['who']->id, $away, true))->values();
        $lead = $all->filter(fn (StaffMember $m): bool => $m->may(Ability::ManageTeam))->map(fn (StaffMember $m): array => ['who' => $m, 'why' => 'next'])->values();

        /** @var Collection<int, array{who: StaffMember, why: string}> */
        return $here->isNotEmpty() ? $here : ($line->isNotEmpty() ? $line : $lead);
    }

    /** @return list<string> */
    public function duty(): array
    {
        return ResultDuty::query()->first()->people ?? [];
    }

    /** @return list<string> Away today */
    public function away(Country $country): array
    {
        $today = $country->today()->toDateString();

        return array_values(array_unique([
            ...array_map(strval(...), array_keys($this->stands->today($country))),
            ...StaffLeave::query()->where('state', 'yes')->where('first_day', '<=', $today)->where('last_day', '>=', $today)->pluck('staff_member_id')->all(),
            ...DaysAway::query()->where('first_day', '<=', $today)->where('last_day', '>=', $today)->pluck('staff_member_id')->all(),
        ]));
    }
}
