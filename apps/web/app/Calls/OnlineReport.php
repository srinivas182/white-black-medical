<?php

declare(strict_types=1);

namespace App\Calls;

use App\Centres\Centre;
use App\Country\Country;
use App\Diary\Visit;
use App\Diary\VisitState;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** All online visits of a centre on one page. Names for the desk, nothing of the chat. */
final readonly class OnlineReport
{
    private const int DAYS = 30;

    private const int WEEKS = 8;

    public function __construct(private CallRoom $room, private RoomRules $rules, private CareRoom $care) {}

    /** Patients who wait now, for the menu. */
    public function waiting(): int
    {
        return $this->visits()->where('state', VisitState::Arrived)->where('starts_at', '>', now()->subHours(12))->where('starts_at', '<', now()->addHours(12))->count();
    }

    /** @return array<string, mixed> */
    public function page(Centre $centre): array
    {
        $country = Country::of($centre->country);
        $today = $country->today();
        $visits = $this->visits()->with(['patient', 'person', 'service'])->where('starts_at', '>=', $today)->where('starts_at', '<', $today->copy()->addDay())->whereNot('state', VisitState::Cancelled)->orderBy('starts_at')->get();
        $calls = Call::query()->whereIn('visit_id', $visits->modelKeys())->get()->keyBy('visit_id');
        $month = Call::query()->where('created_at', '>=', now()->subDays(self::DAYS))->get();
        $over = $month->whereNotNull('ended');
        $waits = $month->filter(fn (Call $c): bool => $c->came_at !== null && $c->admitted_at !== null)->map(fn (Call $c): float => (float) $c->came_at?->diffInMinutes($c->admitted_at));

        return [
            'calls' => $this->room->canCall(),
            'today' => array_values($visits->map(function (Visit $v) use ($calls, $country): array {
                $call = $calls->get($v->id);
                $state = match ($v->state) {
                    VisitState::Arrived => 'waits', VisitState::Inside => 'open', VisitState::Done => 'done', VisitState::Missed => 'missed', default => 'coming',
                };

                return ['id' => $v->id, 'patient' => $v->patient->name(), 'patientId' => $v->patient_id, 'person' => $v->person->name, 'service' => $v->service->name, 'time' => $this->time($v->starts_at, $country), 'state' => $state, 'there' => Call::there($call?->patient_seen_at), 'waited' => $state === 'waits' && $call?->came_at !== null ? (int) $call->came_at->diffInMinutes(now()) : null, 'want' => $call?->want, 'linked' => $this->care->link($v) !== null];
            })->all()),
            'next' => array_values($this->visits()->with(['patient', 'person'])->where('state', VisitState::Booked)->where('starts_at', '>=', $today->copy()->addDay())->orderBy('starts_at')->limit(10)->get()->map(fn (Visit $v): array => ['id' => $v->id, 'patient' => $v->patient->name(), 'day' => $v->starts_at->copy()->setTimezone($country->timezone)->toDateString(), 'time' => $this->time($v->starts_at, $country), 'person' => $v->person->name])->all()),
            'numbers' => ['waiting' => $visits->where('state', VisitState::Arrived)->count(), 'today' => $visits->count(), 'wait' => $waits->isEmpty() ? null : (int) round((float) $waits->avg()), 'enough' => $over->isEmpty() ? null : (int) round(100 * $over->where('ended', 'enough')->count() / $over->count())],
            'ways' => $this->counts($over, 'used', 'ways'), 'ends' => $this->counts($over, 'ended', 'ends'), 'weeks' => $this->weeks($today),
        ];
    }

    /** @return Builder<Visit> */
    private function visits(): Builder
    {
        return Visit::query()->whereHas('service', fn ($q) => $q->where('kind', 'video'));
    }

    /**
     * @param  Collection<int, Call>  $calls
     * @return list<array{name: string, value: int}>
     */
    private function counts(Collection $calls, string $field, string $list): array
    {
        return array_values($calls->countBy($field)->map(fn (int $n, string $key): array => ['name' => $this->rules->title($list, $key), 'value' => $n])->sortByDesc('value')->all());
    }

    /** @return array{labels: list<string>, online: list<int>} */
    private function weeks(Carbon $today): array
    {
        $monday = $today->copy()->startOfWeek();
        $done = $this->visits()->where('state', VisitState::Done)->where('starts_at', '>=', $monday->copy()->subWeeks(self::WEEKS - 1))->get(['id', 'centre_id', 'service_id', 'starts_at', 'state']);
        [$labels, $online] = [[], []];

        for ($i = self::WEEKS - 1; $i >= 0; $i--) {
            $from = $monday->copy()->subWeeks($i);
            $labels[] = $from->format('j M');
            $online[] = $done->filter(fn (Visit $v): bool => $v->starts_at->gte($from) && $v->starts_at->lt($from->copy()->addWeek()))->count();
        }

        return ['labels' => $labels, 'online' => $online];
    }

    private function time(Carbon $at, Country $country): string
    {
        return $at->copy()->setTimezone($country->timezone)->format('H:i');
    }
}
