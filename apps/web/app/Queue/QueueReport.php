<?php

declare(strict_types=1);

namespace App\Queue;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Diary\Diary;
use App\Diary\Room;
use App\Diary\Visit;
use App\Look\Looks;
use App\Prices\Service;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** The queue in the shape that screens need, for website, app and the television in the waiting room. */
final readonly class QueueReport
{
    /** So long a number stays on the television after it was called. */
    private const int SHOWN_MINUTES = 10;

    public function __construct(private QueueBook $book, private Diary $diary, private Screens $screens, private CheckInCode $code, private Looks $looks) {}

    /** @return array<string, mixed> */
    public function page(Centre $centre): array
    {
        $country = Country::of($centre->country);
        $waiting = $this->book->waiting($country);
        $inside = $this->book->inside($country);
        $rooms = Room::query()->where('active', true)->orderBy('name')->get();

        return [
            'waiting' => $waiting->map(fn (Place $p): array => [...$this->line($p, $country), 'waited' => $this->minutesSince($p->visit->arrived_at), 'urgency' => $p->urgency->key(), 'because' => $p->urgent_because, 'skipped' => $p->skipped, 'byPatient' => $p->by_patient, 'about' => QueueBook::estimate($p, $waiting, $inside)['minutes']])->all(),
            'rooms' => $rooms->map(fn (Room $r): array => ['id' => $r->id, 'name' => $r->name, 'who' => $this->who($inside->firstWhere('room_id', $r->id), $country)])->all(),
            'elsewhere' => $inside->filter(fn (Place $p): bool => $p->room_id === null || ! $rooms->contains('id', $p->room_id))->map(fn (Place $p): ?array => $this->who($p, $country))->values()->all(),
            'numbers' => $this->numbers($country, $waiting),
            'hours' => $this->hours($country),
            'code' => $this->code->of($centre),
            'screens' => $this->screens->of($centre),
            'people' => $this->diary->people()->map(fn (StaffMember $m): array => ['id' => $m->id, 'name' => $m->name])->all(),
            'services' => Service::query()->where('offered', true)->orderBy('name')->get()->map(fn (Service $s): array => ['id' => $s->id, 'name' => $s->name, 'minutes' => $s->minutes])->all(),
        ];
    }

    /**
     * Numbers and rooms only. No name of a patient ever leaves through here.
     *
     * @return array{centre: string, look: array{colour: ?string, logo: ?string}, called: list<array{number: int, where: string, at: int}>, waiting: int, code: string, time: string}
     */
    public function screen(Centre $centre): array
    {
        $country = Country::of($centre->country);

        return [
            'centre' => ($look = $this->looks->of($centre))->name(), 'look' => $look->front(),
            'called' => array_values($this->book->inside($country)->filter(fn (Place $p): bool => $p->called_at?->gt(now()->subMinutes(self::SHOWN_MINUTES)) ?? false)->take(6)->map(fn (Place $p): array => ['number' => $p->number, 'where' => $this->where($p), 'at' => (int) $p->called_at?->getTimestamp()])->all()),
            'waiting' => $this->book->waiting($country)->count(),
            'code' => $this->code->of($centre),
            'time' => now($country->timezone)->format('H:i'),
        ];
    }

    public function where(Place $p): string
    {
        return $p->room->name ?? $p->visit->person->name;
    }

    /** @return array<string, mixed> */
    private function line(Place $p, Country $country): array
    {
        $v = $p->visit;

        return [
            'id' => $p->id, 'visit' => $v->id, 'number' => $p->number, 'patient' => $v->patient->name(), 'patientId' => $v->patient_id, 'unchecked' => $v->patient->unchecked, 'person' => $v->person->name, 'personId' => $v->staff_member_id, 'anyone' => $p->anyone,
            'service' => $v->service->name, 'booked' => $v->walk_in ? null : $v->starts_at->copy()->setTimezone($country->timezone)->format('H:i'),
        ];
    }

    /** @return ?array<string, mixed> */
    private function who(?Place $p, Country $country): ?array
    {
        return $p === null ? null : [...$this->line($p, $country), 'inside' => $this->minutesSince($p->visit->inside_at), 'planned' => (int) $p->visit->starts_at->diffInMinutes($p->visit->ends_at)];
    }

    /**
     * @param  Collection<int, Place>  $waiting
     * @return array{waiting: int, longest: int, urgent: int, average: ?int, seen: int, walkIns: int}
     */
    private function numbers(Country $country, Collection $waiting): array
    {
        $n = $this->today($country)->selectRaw('count(inside_at) as seen, count(*) filter (where walk_in) as walk_ins, avg(greatest(0, extract(epoch from inside_at - arrived_at))) / 60 as average')->first();

        return [
            'waiting' => $waiting->count(), 'longest' => (int) $waiting->max(fn (Place $p): int => $this->minutesSince($p->visit->arrived_at)), 'urgent' => $waiting->filter(fn (Place $p): bool => $p->urgency !== Urgency::Normal)->count(),
            'average' => isset($n->average) ? (int) round((float) $n->average) : null, 'seen' => (int) ($n->seen ?? 0), 'walkIns' => (int) ($n->walk_ins ?? 0),
        ];
    }

    /** @return array{labels: list<string>, came: list<int>, waited: list<int>} */
    private function hours(Country $country): array
    {
        $found = $this->today($country)->selectRaw('extract(hour from arrived_at at time zone ?)::int as hour, count(*) as came, coalesce(avg(greatest(0, extract(epoch from inside_at - arrived_at))) / 60, 0) as waited', [$country->timezone])->groupBy('hour')->get()->keyBy('hour');
        $from = min(8, (int) ($found->keys()->min() ?? 8));
        $to = max(16, (int) ($found->keys()->max() ?? 16));
        $labels = $came = $waited = [];

        for ($h = $from; $h <= $to; $h++) {
            $labels[] = sprintf('%02d:00', $h);
            $came[] = (int) ($found[$h]->came ?? 0);
            $waited[] = (int) round((float) ($found[$h]->waited ?? 0));
        }

        return ['labels' => $labels, 'came' => $came, 'waited' => $waited];
    }

    private function today(Country $country): Builder
    {
        return Visit::query()->toBase()->where('arrived_at', '>=', $country->today())->where('arrived_at', '<', $country->today()->addDay());
    }

    private function minutesSince(?Carbon $at): int
    {
        return $at === null ? 0 : max(0, (int) $at->diffInMinutes(now()));
    }
}
