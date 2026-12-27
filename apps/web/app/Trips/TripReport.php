<?php

declare(strict_types=1);

namespace App\Trips;

use App\Care\StoryLines;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Look\Looks;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Emergency trips in the shape that screens need.
 *
 * @phpstan-import-type Entry from StoryLines
 */
final readonly class TripReport
{
    private const int MOST = 40;

    public function __construct(private TripRules $rules, private TripBook $book, private CardDoor $cards, private StoryLines $stories, private Looks $looks) {}

    /** The own open trips, and whoever is on the way to this centre. */
    public function waiting(StaffMember $me): int
    {
        return Trip::query()->where('state', 'on')->where(fn ($q) => $q->where('made_by', $me->id)->orWhere('to_us', true))->count();
    }

    /** @return array<string, mixed> */
    public function board(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $from = Carbon::now($country->timezone)->startOfWeek()->subWeeks($this->rules->number('weeks') - 1);
        $trips = Trip::query()->where(fn ($q) => $q->where('state', 'on')->orWhere('started_at', '>=', $from->copy()->utc()))->orderByDesc('started_at')->limit(2000)->get()->toBase();
        $names = StaffMember::query()->get()->pluck('name', 'id');
        $row = fn (Trip $t): array => $this->row($t, $names, $me, $country);
        $month = now()->subDays(30);
        $old = $trips->filter(fn (Trip $t): bool => $t->state !== 'on');
        $late = TripLine::query()->where('late', true)->where('created_at', '>=', $month)->distinct()->pluck('trip_id')->flip();
        $marks = $this->marks($old->where('state', 'handed')->where('started_at', '>=', $month));
        $weeks = array_map(fn (int $i): Carbon => $from->copy()->addWeeks($i), range(0, $this->rules->number('weeks') - 1));

        return [
            // Whoever comes to us first, the soonest on top.
            'open' => array_values($trips->where('state', 'on')->sortBy(fn (Trip $t): string => ($t->to_us ? '0' : '1').($t->due_at?->toIso8601String() ?? '9'))->map($row)->all()),
            'old' => array_values($old->take(self::MOST)->map(fn (Trip $t): array => [...$row($t), 'late' => $late->has($t->id)])->all()),
            'numbers' => ['on' => $trips->where('state', 'on')->count(), 'coming' => $trips->where('state', 'on')->where('to_us', true)->count(), 'handed' => $old->where('state', 'handed')->where('started_at', '>=', $month)->count(), 'late' => $late->count(), 'whole' => $marks['whole']],
            'parts' => $marks['parts'],
            'weeks' => ['labels' => array_map(fn (Carbon $w): string => $w->format('j M'), $weeks), 'values' => array_map(fn (Carbon $w): int => $trips->filter(fn (Trip $t): bool => $t->started_at->gte($w) && $t->started_at->lt($w->copy()->addWeek()))->count(), $weeks)],
        ];
    }

    /** @return array<string, mixed> One trip, for the crew and for whoever takes over */
    public function page(Trip $trip, Centre $centre, ?StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $names = StaffMember::query()->get()->pluck('name', 'id');
        $lines = $trip->lines()->get()->toBase();
        $gone = $lines->where('kind', 'undo')->map(fn (TripLine $l): string => (string) $l->body['key'])->flip();
        $mine = $me !== null && $trip->made_by === $me->id;

        return [
            ...$this->row($trip, $names, $me, $country), 'key' => $trip->key, 'who' => $trip->who, 'mine' => $mine, 'read' => $this->book->newest($trip), 'centre' => $this->looks->of($centre)->name(),
            // The person who takes over is somebody else.
            'mayTake' => $me !== null && ! $mine && $trip->state === 'on' && $trip->to_us, 'filed' => $trip->patient_id === null || $me === null ? null : $trip->patient_id,
            'card' => $mine ? $this->cards->read($trip, $me) : null,
            'lines' => array_values($lines->whereIn('kind', ['tap', 'values', 'words', 'card'])->map(fn (TripLine $l): array => ['key' => $l->key, 'kind' => $l->kind, 'body' => (object) $l->body, 'at' => $l->at->toIso8601String(), 'clock' => $l->at->copy()->setTimezone($country->timezone)->format('H:i'), 'gone' => $gone->has($l->key), 'late' => $l->late])->all()),
        ];
    }

    /** @return array<string, mixed> What the app needs to go on without internet */
    public function pack(Centre $centre, StaffMember $me): array
    {
        return ['meId' => $me->id, 'centre' => ['id' => $centre->id, 'name' => $this->looks->of($centre)->name()], 'emergency' => Country::of($centre->country)->emergency,
            'trips' => array_values(Trip::query()->where(['made_by' => $me->id, 'state' => 'on'])->latest('started_at')->limit(10)->get()->toBase()->map(fn (Trip $t): array => $this->page($t, $centre, $me))->all())];
    }

    /**
     * For the story of a patient, when somebody has put the trip into the file.
     *
     * @param  list<string>  $files
     * @return list<Entry>
     */
    public function entries(array $files, Centre $centre, string $name): array
    {
        $names = StaffMember::query()->get()->pluck('name', 'id');

        return array_values(Trip::query()->whereIn('patient_id', $files)->latest('started_at')->limit(50)->get()->toBase()->map(fn (Trip $t): array => $this->stories->entry($t->id, 'trip', $this->stories->here($t->started_at, $centre), "Emergency trip {$t->number}", text: $t->taken === null ? null : "Handed over to {$t->taken['name']}, {$t->taken['job']}, {$t->taken['place']}", by: (string) $names->get($t->made_by), centre: $name))->all());
    }

    /**
     * @param  Collection<array-key, mixed>  $names
     * @return array<string, mixed>
     */
    private function row(Trip $t, Collection $names, ?StaffMember $me, Country $country): array
    {
        $here = fn (?Carbon $at): ?string => $at?->copy()->setTimezone($country->timezone)->format('Y-m-d H:i');

        return [
            'id' => $t->id, 'number' => $t->number, 'state' => $t->state, 'name' => $t->name(), 'age' => $t->who['age'], 'crew' => (string) $names->get($t->made_by), 'own' => $t->made_by === $me?->id, 'started' => $here($t->started_at),
            'toUs' => $t->to_us, 'due' => $t->due_at === null ? null : ['at' => $here($t->due_at), 'minutes' => (int) round(now()->diffInMinutes($t->due_at))], 'ended' => $t->ended === null ? null : $this->rules->ends[$t->ended],
            'taken' => $t->taken === null ? null : [...$t->taken, 'way' => $this->rules->ways[$t->taken['way']], 'at' => $here($t->handed_at)],
        ];
    }

    /**
     * The middle of how long each part takes. Only the times are counted, nothing about a patient.
     *
     * @param  Collection<int, Trip>  $trips
     * @return array{whole: ?int, parts: list<array{name: string, value: int}>}
     */
    private function marks(Collection $trips): array
    {
        $at = TripLine::query()->whereIn('trip_id', $trips->pluck('id')->all())->whereNotNull('mark')->orderByDesc('at')->get(['id', 'centre_id', 'trip_id', 'mark', 'at'])->groupBy('trip_id')->map(fn (Collection $l): Collection => $l->pluck('at', 'mark'));
        $middle = function (string $from, string $to) use ($trips, $at): ?int {
            $all = $trips->map(function (Trip $t) use ($from, $to, $at): ?int {
                $of = fn (string $mark): ?Carbon => $mark === 'handed' ? $t->handed_at : ($at->get($t->id)?->get($mark));

                return $of($from) === null || $of($to) === null || $of($to)->lt($of($from)) ? null : (int) $of($from)->diffInMinutes($of($to));
            })->filter(fn (?int $m): bool => $m !== null);

            return $all->isEmpty() ? null : (int) round((float) $all->median());
        };
        $parts = [];

        foreach (['Call to patient' => ['called', 'there'], 'With the patient' => ['there', 'leave'], 'On the road' => ['leave', 'door'], 'Door to handover' => ['door', 'handed']] as $name => [$from, $to]) {
            ($minutes = $middle($from, $to)) === null || $parts[] = ['name' => $name, 'value' => $minutes];
        }

        return ['whole' => $middle('there', 'handed'), 'parts' => $parts];
    }
}
