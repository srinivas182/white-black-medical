<?php

declare(strict_types=1);

namespace App\Diary;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Refusal;
use Illuminate\Support\Carbon;

/** Working hours, days away and rooms. */
final readonly class Planner
{
    public function __construct(private Diary $diary, private ActivityLog $log) {}

    /** @param  list<array{weekday: int, starts: string, ends: string, break_from: ?string, break_to: ?string}>  $days */
    public function hours(string $person, array $days, StaffMember $by): void
    {
        $member = $this->person($person);
        $rows = [];

        foreach ($days as $d) {
            $name = Carbon::now()->startOfWeek()->addDays($d['weekday'] - 1)->format('l');
            $edges = $d['break_from'] !== null && $d['break_to'] !== null ? [$d['starts'], $d['break_from'], $d['break_to'], $d['ends']] : [$d['starts'], $d['ends']];
            $sorted = array_unique($edges);
            sort($sorted);

            if ($sorted !== $edges) {
                throw new Refusal("Check {$name}: the times must go from early to late.");
            }

            foreach (array_chunk($edges, 2) as [$from, $to]) {
                $rows[] = ['staff_member_id' => $member->id, 'weekday' => $d['weekday'], 'starts' => $from, 'ends' => $to];
            }
        }

        WorkHours::query()->where('staff_member_id', $member->id)->delete();
        array_map(fn (array $row): WorkHours => WorkHours::create($row), $rows);
        $this->log->centre($by, 'diary.hours', ['person' => $member->name]);
    }

    /** @return int How many visits stand on these days. They stay, and have to be moved by hand. */
    public function away(string $person, string $first, string $last, Centre $centre, StaffMember $by): int
    {
        $member = $this->person($person);
        $country = Country::of($centre->country);

        if ($last < $first || $last < $country->today()->toDateString()) {
            throw new Refusal('Choose a last day that is not before the first day, and not in the past.');
        }

        DaysAway::create(['staff_member_id' => $member->id, 'first_day' => $first, 'last_day' => $last]);
        $this->log->centre($by, 'diary.away', ['person' => $member->name, 'from' => Carbon::parse($first)->format('j M'), 'to' => Carbon::parse($last)->format('j M')]);

        return Visit::query()->where(['staff_member_id' => $member->id, 'state' => VisitState::Booked])
            ->where('starts_at', '>=', Carbon::parse($first, $country->timezone))->where('starts_at', '<', Carbon::parse($last, $country->timezone)->addDay())->count();
    }

    public function back(string $id, StaffMember $by): void
    {
        $away = DaysAway::query()->findOrFail($id);
        $away->delete();
        $this->log->centre($by, 'diary.back', ['person' => StaffMember::query()->findOrFail($away->staff_member_id)->name]);
    }

    public function room(string $name, StaffMember $by): void
    {
        $room = Room::query()->whereRaw('lower(name) = lower(?)', [$name])->first();

        if ($room !== null && $room->active) {
            throw new Refusal("You already have a room called {$name}.");
        }

        $room === null ? Room::create(['name' => $name]) : $room->update(['active' => true]);
        $this->log->centre($by, 'diary.room', ['room' => $name]);
    }

    public function closeRoom(string $id, StaffMember $by): void
    {
        $room = Room::query()->findOrFail($id);
        $room->update(['active' => false]);
        $this->log->centre($by, 'diary.room_closed', ['room' => $room->name]);
    }

    private function person(string $id): StaffMember
    {
        return $this->diary->people()->first(fn (StaffMember $m): bool => $m->id === $id) ?? abort(404);
    }
}
