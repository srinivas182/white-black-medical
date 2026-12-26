<?php

declare(strict_types=1);

namespace App\Diary;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Look\Looks;
use App\Messages\Messenger;
use App\Prices\Payer;
use App\Prices\PriceList;
use App\Prices\Service;
use App\Refusal;
use Illuminate\Support\Facades\DB;

/**
 * "Available now" for online visits. It never promises what nobody keeps: it ends after the chosen time, when the doctor is silent,
 * while another visit runs or begins soon, and when the doctor does not come to a patient who went in.
 */
final readonly class AvailableNow
{
    public function __construct(private OnlineTimes $times, private OnlineRules $rules, private Diary $diary, private ActivityLog $log, private Messenger $messenger, private Looks $looks) {}

    public function start(StaffMember $me, string $serviceId, int $minutes, Centre $centre): OnlineDoctor
    {
        $this->times->on() || abort(404);
        $service = Service::query()->where(['offered' => true, 'kind' => 'video'])->find($serviceId) ?? throw new Refusal('Choose an online service.');

        if (PriceList::load()->on(Country::of($centre->country)->today()->toDateString(), $service->id, Payer::Cash, $me->id) === null) {
            throw new Refusal("{$service->name} has no price yet. A patient has to know it before the visit.");
        }

        $row = OnlineDoctor::of($me->id);
        $row->fill(['now_service_id' => $service->id, 'now_until' => now()->addMinutes($minutes), 'now_seen_at' => now()])->save();
        $this->show($centre);
        $this->log->centre($me, 'online.now_on', ['until' => $this->time($row, $centre)]);

        return $row;
    }

    public function stop(StaffMember $member, Centre $centre, ?StaffMember $by): void
    {
        $row = OnlineDoctor::query()->whereNotNull('now_until')->find($member->id);

        if ($row === null) {
            return;
        }

        $row->update(['now_until' => null, 'now_seen_at' => null]);
        $this->show($centre);
        $this->log->centre($by, 'online.now_off', ['person' => $member->name]);
    }

    /** Somebody works on the screen: a sign of life. At most once a minute into the database. */
    public function seen(StaffMember $me, Centre $centre): void
    {
        $touched = OnlineDoctor::query()->whereKey($me->id)->where('now_until', '>', now())->where('now_seen_at', '<', now()->subMinute())->where('now_seen_at', '>', now()->subMinutes($this->rules->number('silentMinutes')))->update(['now_seen_at' => now()]);
        $touched > 0 && $this->show($centre);
    }

    /**
     * Who can take a patient this minute.
     *
     * @return list<array{id: string, name: string, service: string, serviceName: string, minutes: int, price: int}>
     */
    public function who(Centre $centre): array
    {
        if (! $this->times->on()) {
            return [];
        }

        $rows = OnlineDoctor::query()->where('now_until', '>', now())->where('now_seen_at', '>', now()->subMinutes($this->rules->number('silentMinutes')))->get()->keyBy('staff_member_id');

        if ($rows->isEmpty()) {
            return [];
        }

        $services = Service::query()->where(['offered' => true, 'kind' => 'video'])->whereKey($rows->pluck('now_service_id'))->get()->keyBy('id');
        $prices = PriceList::load();
        $today = Country::of($centre->country)->today()->toDateString();
        $free = [];

        foreach ($this->diary->people() as $person) {
            $service = $services->get($rows->get($person->id)->now_service_id ?? '');
            $price = $service === null ? null : $prices->on($today, $service->id, Payer::Cash, $person->id);

            if ($service !== null && $price !== null && ! $this->busy($person->id, $service->minutes)) {
                $free[] = ['id' => $person->id, 'name' => $person->name, 'service' => $service->id, 'serviceName' => $service->name, 'minutes' => $service->minutes, 'price' => $price];
            }
        }

        return $free;
    }

    public function take(string $staffId, string $patientId, string $reason, string $key, Centre $centre, string $link): Visit
    {
        // Two patients tap at the same moment: one after the other.
        DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["now:{$staffId}"]);
        $found = array_find($this->who($centre), fn (array $w): bool => $w['id'] === $staffId) ?? throw new Refusal('The doctor is not free any more. Choose a time instead.');
        $visit = $this->diary->atOnce(Service::query()->findOrFail($found['service']), $staffId, $patientId, $reason, $key, $centre, $link);
        $this->show($centre);
        $this->messenger->toStaff('online_now', ['centre' => $this->looks->of($centre)->messageName(), 'link' => route('centre.online')], StaffMember::query()->findOrFail($staffId)->phone);

        return $visit;
    }

    /**
     * Nobody came to a patient who went in. The visit is cancelled free, and the doctor is not shown any more.
     *
     * @return int How many patients were told
     */
    public function clear(Centre $centre): int
    {
        $late = Visit::query()->with('patient')->where('at_once', true)->whereIn('state', [VisitState::Booked, VisitState::Arrived])->where('starts_at', '<', now()->subMinutes($this->rules->number('waitMinutes')))->get();

        foreach ($late as $visit) {
            $visit->update(['state' => VisitState::Cancelled, 'cancelled_because' => 'The doctor did not come in time']);
            $this->log->centre(null, 'online.now_missed', ['person' => $visit->patient->name()], patientId: $visit->patient_id);
            $this->stop(StaffMember::query()->findOrFail($visit->staff_member_id), $centre, null);
            $visit->patient->phone === null || $visit->patient->messages !== 'yes' || $this->messenger->toPatient('now_missed', ['centre' => $this->looks->of($centre)->messageName(), 'link' => route('me.places')], $visit->patient);
        }

        $this->show($centre);

        return $late->count();
    }

    /** @return ?array{until: string, silent: bool, service: string} For the doctor's own page */
    public function mine(StaffMember $me, Centre $centre): ?array
    {
        $row = $this->times->on() ? OnlineDoctor::query()->where('now_until', '>', now())->find($me->id) : null;

        return $row === null || $row->now_service_id === null ? null : ['until' => $this->time($row, $centre), 'silent' => $row->now_seen_at === null || $row->now_seen_at->lt(now()->subMinutes($this->rules->number('silentMinutes'))), 'service' => $row->now_service_id];
    }

    /** The list of centres shows it too. Only a hint: inside the centre it is asked again. */
    private function show(Centre $centre): void
    {
        DB::table('booking_places')->where('for_centre_id', $centre->id)->update(['now_until' => $this->who($centre) === [] ? null : now()->addMinutes($this->rules->number('silentMinutes'))]);
    }

    /** Another visit runs, waits, or begins before this one would end. */
    private function busy(string $staffId, int $minutes): bool
    {
        return Visit::query()->where('staff_member_id', $staffId)->where('walk_in', false)->where(fn ($q) => $q
            ->where(fn ($now) => $now->where('state', VisitState::Inside)->where('starts_at', '>', now()->subHours(12)))
            // Also a visit that was finished early: its time in the diary is still taken, and the database refuses a second one.
            ->orWhere(fn ($next) => $next->whereNotIn('state', [VisitState::Cancelled, VisitState::Missed])->where('starts_at', '<', now()->startOfMinute()->addMinutes($minutes))->where('ends_at', '>', now()->startOfMinute()))
        )->exists();
    }

    private function time(OnlineDoctor $row, Centre $centre): string
    {
        return (string) $row->now_until?->copy()->setTimezone(Country::of($centre->country)->timezone)->format('H:i');
    }
}
