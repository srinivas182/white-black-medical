<?php

declare(strict_types=1);

namespace App\Ambulances;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Identity\Account;
use App\Identity\Phone;
use App\Look\Looks;
use App\Messages\Messenger;
use App\Patients\Patient;
use App\Refusal;
use App\Tenancy\CentreContext;
use App\Updates\Updates;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The side of the centre: which services it works with, and what it asks them for. This is not the emergency number, and each page says so.
 *
 * @phpstan-import-type Spot from AmbulanceAsk
 *
 * @phpstan-type Said array{who: array{name: string, born: ?string}, patient: ?int, words: string, call: array{name: string, phone: string}, from: Spot, to: Spot, level: string, can: list<string>, at: ?Carbon, services: list<string>, key: string}
 */
final readonly class AmbulanceDesk
{
    public const string UPDATE = 'ambulances';

    public function __construct(private AmbulanceRules $rules, private Updates $updates, private ActivityLog $log, private Messenger $messenger, private Looks $looks, private CentreContext $context) {}

    public function on(Centre $centre): bool
    {
        return $this->updates->has(self::UPDATE, $centre);
    }

    /** The service gets no page before one of its people has signed in with this phone. */
    public function invite(string $name, string $person, Phone $phone, string $licence, string $key, Centre $centre, StaffMember $me): void
    {
        $this->alone('links', function () use ($name, $person, $phone, $licence, $key, $centre, $me): void {
            if (AmbulanceLink::query()->where('key', $key)->exists()) {
                return;
            }

            $licence < Country::of($centre->country)->today()->toDateString() && throw new Refusal('This licence has ended. Ask the service for the new one.');
            AmbulanceLink::query()->where('state', '<>', 'stopped')->count() >= $this->rules->number('mostServices') && throw new Refusal("At most {$this->rules->number('mostServices')} services. End one that you do not use.");
            $link = AmbulanceLink::create(['key' => $key, 'made_by' => $me->id, 'name' => $name, 'person' => $person, 'phone' => (string) $phone, 'licence_until' => $licence]);
            DB::table('ambulance_doors')->insert(['id' => (string) str()->uuid7(), 'link_id' => $link->id, 'for_centre_id' => $centre->id, 'account_id' => Account::forPhone($phone)->id, 'created_at' => now()]);
            $this->messenger->toStaff('ambulance_invited', ['name' => $person, 'centre' => $this->looks->of($centre)->messageName(), 'days' => (string) $this->rules->number('invitationDays'), 'link' => route('sign-in')], (string) $phone);
            $this->log->centre($me, 'ambulance.invited', ['name' => $name]);
        });
    }

    public function licence(string $id, string $until, Centre $centre, StaffMember $me): void
    {
        $until < Country::of($centre->country)->today()->toDateString() && throw new Refusal('This day is over. Look at the new licence.');
        $link = AmbulanceLink::query()->where('state', '<>', 'stopped')->findOrFail($id);
        $link->update(['licence_until' => $until]);
        $this->log->centre($me, 'ambulance.licence', ['name' => $link->name]);
    }

    /** The next click of this service is refused. A trip that is on goes to its end first. */
    public function stop(string $id, StaffMember $me): void
    {
        $this->alone('links', function () use ($id, $me): void {
            $link = AmbulanceLink::query()->where('state', '<>', 'stopped')->findOrFail($id);
            $link->service_id !== null && AmbulanceAsk::query()->where('service_id', $link->service_id)->whereNull('ended_at')->exists() && throw new Refusal('This service is on a trip for you now. End that first.');
            $link->update(['state' => 'stopped', 'ended_by' => $me->id, 'ended_at' => now()]);
            DB::table('ambulance_doors')->where('link_id', $link->id)->delete();
            $link->service_id === null || DB::table('ambulance_sends')->where(['service_id' => $link->service_id, 'for_centre_id' => $this->context->requireCentreId(), 'state' => 'open'])->update(['state' => 'gone']);
            $this->log->centre($me, 'ambulance.stopped', ['name' => $link->name]);
        });
    }

    /** @param  Spot  $spot */
    public function place(array $spot, string $key, StaffMember $me): void
    {
        $this->alone('links', function () use ($spot, $key, $me): void {
            if (! AmbulancePlace::query()->where('key', $key)->exists()) {
                AmbulancePlace::query()->whereNull('off_at')->count() >= $this->rules->number('mostPlaces') && throw new Refusal("At most {$this->rules->number('mostPlaces')} places. Take one away first.");
                AmbulancePlace::create([...$spot, 'key' => $key, 'made_by' => $me->id]);
                $this->log->centre($me, 'ambulance.place', ['name' => $spot['name']]);
            }
        });
    }

    public function placeOff(string $id, StaffMember $me): void
    {
        $place = AmbulancePlace::query()->whereNull('off_at')->findOrFail($id);
        $place->update(['off_by' => $me->id, 'off_at' => now()]);
        $this->log->centre($me, 'ambulance.place_off', ['name' => $place->name]);
    }

    /** @param  Said  $said */
    public function ask(array $said, Centre $centre, StaffMember $me): AmbulanceAsk
    {
        return $this->alone('asks', function () use ($said, $centre, $me): AmbulanceAsk {
            $known = AmbulanceAsk::query()->where('key', $said['key'])->first();

            if ($known !== null) {
                return $known;
            }

            AmbulanceAsk::query()->whereNull('ended_at')->count() >= $this->rules->number('mostOpen') && throw new Refusal('Too many requests are open. Look through the list first.');
            $said['from']['address'] === $said['to']['address'] && throw new Refusal('Both places are the same.');
            $said['at'] !== null && ($said['at']->isPast() || $said['at']->gt(now()->addDays($this->rules->number('aheadDays')))) && throw new Refusal("Choose a time from now on, at most {$this->rules->number('aheadDays')} days ahead.");
            $links = $this->links($centre)->whereIn('service_id', $said['services']);
            $links->count() === count(array_unique($said['services'])) || throw new Refusal('One of these services cannot be asked now. Load the page again.');
            $patient = $said['patient'] === null ? null : Patient::query()->where('file_number', $said['patient'])->first();

            if ($said['patient'] !== null && ($patient === null || $patient->birth_date !== $said['who']['born'])) {
                throw new Refusal('This file number and this birth date do not belong together. Look at the file once more.');
            }

            $ask = AmbulanceAsk::create([
                'key' => $said['key'], 'made_by' => $me->id, 'number' => (int) AmbulanceAsk::query()->max('number') + 1, 'patient_id' => $patient?->id, 'who' => $said['who'], 'words' => $said['words'], 'call' => $said['call'],
                'from_place' => $this->marked($said['from']), 'to_place' => $this->marked($said['to']), 'level' => $said['level'], 'can' => $said['can'], 'for_at' => $said['at'],
            ]);
            $this->step($ask, 'asked', $me);

            foreach ($links as $link) {
                DB::table('ambulance_sends')->insert(['id' => (string) str()->uuid7(), 'ask_id' => $ask->id, 'service_id' => $link->service_id, 'for_centre_id' => $centre->id, 'state' => 'open', 'created_at' => now()]);
                $this->tell((string) $link->service_id, 'ambulance_asked', $centre);
            }

            $this->log->centre($me, 'ambulance.asked', ['number' => (string) $ask->number, 'person' => $said['who']['name']], patientId: $patient?->id);

            return $ask;
        });
    }

    /** Words for the crew while it is on. */
    public function say(string $id, string $words, StaffMember $me): void
    {
        $this->alone('asks', function () use ($id, $words, $me): void {
            $ask = AmbulanceAsk::query()->findOrFail($id);
            $ask->open() || throw new Refusal('This trip has ended.');
            $this->step($ask, 'said', $me, $words);
        });
    }

    public function off(string $id, string $why, StaffMember $me, Centre $centre): void
    {
        $this->alone('asks', function () use ($id, $why, $me, $centre): void {
            $ask = AmbulanceAsk::query()->findOrFail($id);
            $ask->open() || throw new Refusal('This trip has ended already.');
            in_array($ask->state, ['left', 'arrived'], true) && throw new Refusal('The patient is in the car. Only the crew can end it now. Call them.');
            $ask->running() && $ask->service_id !== null && $this->tell($ask->service_id, 'ambulance_off', $centre);
            $ask->update(['state' => 'off', 'ended_at' => now(), 'ended_why' => $why]);
            DB::table('ambulance_sends')->where('ask_id', $ask->id)->whereIn('state', ['open', 'taken'])->update(['state' => 'ended']);
            AmbulanceTeam::query()->where('busy_for', $ask->id)->update(['busy_for' => null]);
            $this->step($ask, 'off', $me);
            $this->log->centre($me, 'ambulance.off', ['number' => (string) $ask->number, 'why' => $this->rules->off[$why]], patientId: $ask->patient_id);
        });
    }

    /**
     * Services that can be asked today.
     *
     * @return Collection<int, AmbulanceLink>
     */
    public function links(Centre $centre): Collection
    {
        return AmbulanceLink::query()->where('state', 'on')->where('licence_until', '>=', Country::of($centre->country)->today()->toDateString())->orderBy('name')->get()->toBase();
    }

    /**
     * An own door is no secret. An address that somebody typed can be the home of the patient.
     *
     * @param  Spot  $spot
     * @return Spot
     */
    private function marked(array $spot): array
    {
        $own = AmbulancePlace::query()->whereNull('off_at')->where(['name' => $spot['name'], 'address' => $spot['address']])->first();

        return [...$spot, 'lat' => $own?->lat, 'long' => $own?->long, 'typed' => $own === null];
    }

    private function step(AmbulanceAsk $ask, string $kind, StaffMember $me, ?string $words = null): void
    {
        AmbulanceStep::create(['ask_id' => $ask->id, 'kind' => $kind, 'side' => 'centre', 'by' => $me->name, 'words' => $words]);
    }

    /** To the control room. No patient and no place stands in it. */
    public function tell(string $service, string $template, Centre $centre): void
    {
        foreach (AmbulancePerson::query()->where(['service_id' => $service, 'role' => 'room', 'state' => 'active'])->orderBy('id')->limit(3)->get() as $p) {
            $this->messenger->toStaff($template, ['centre' => $this->looks->of($centre)->messageName(), 'link' => route('sign-in')], $p->phone);
        }
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    private function alone(string $what, Closure $work): mixed
    {
        return DB::transaction(function () use ($what, $work): mixed {
            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["ambulance-{$what}:{$this->context->requireCentreId()}"]);

            return $work();
        });
    }
}
