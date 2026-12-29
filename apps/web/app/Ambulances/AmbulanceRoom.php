<?php

declare(strict_types=1);

namespace App\Ambulances;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Identity\Account;
use App\Identity\Phone;
use App\Messages\Messenger;
use App\Refusal;
use App\Tenancy\CentreContext;
use Closure;
use Illuminate\Support\Facades\DB;

/** The side of the service: control room and crews. Each step looks again if this service may still work for this centre. */
final readonly class AmbulanceRoom
{
    /** What comes after what. */
    private const array NEXT = ['taken' => 'way', 'way' => 'there', 'there' => 'left', 'left' => 'arrived'];

    public function __construct(private AmbulanceRules $rules, private AmbulanceDesk $desk, private CentreContext $context, private ActivityLog $log, private Messenger $messenger) {}

    /** Somebody with an invitation opens a new service, or takes one where this person works in the control room already. */
    public function join(string $door, ?string $service, string $name, string $phone, Account $account): AmbulanceService
    {
        return DB::transaction(function () use ($door, $service, $name, $phone, $account): AmbulanceService {
            $row = DB::table('ambulance_doors')->where(['id' => $door, 'account_id' => $account->id])->whereNull('service_id')->lockForUpdate()->first() ?? abort(404);
            $of = $service === null ? AmbulanceService::create(['name' => $name, 'phone' => $phone])
                : AmbulanceService::query()->whereIn('id', AmbulancePerson::query()->where(['account_id' => $account->id, 'role' => 'room', 'state' => 'active'])->select('service_id'))->findOrFail($service);

            $this->inside((string) $row->for_centre_id, function (Centre $centre) use ($row, $of, $service, $account): void {
                $link = AmbulanceLink::query()->where('state', 'invited')->find((string) $row->link_id);
                ($link === null || $link->created_at->copy()->addDays($this->rules->number('invitationDays'))->isPast()) && throw new Refusal('This invitation has ended. Ask the medical centre for a new one.');
                AmbulanceLink::query()->where(['state' => 'on', 'service_id' => $of->id])->exists() && throw new Refusal('This service works with this centre already.');
                $link->update(['service_id' => $of->id, 'state' => 'on']);
                $service === null && AmbulancePerson::create(['service_id' => $of->id, 'account_id' => $account->id, 'name' => $link->person, 'phone' => $link->phone, 'role' => 'room', 'state' => 'active', 'invited_at' => now()]);
                $this->log->centre(null, 'ambulance.joined', ['name' => $of->name], actor: "{$link->person}, from outside");
            }) ?? abort(404);
            DB::table('ambulance_doors')->where('id', $door)->update(['service_id' => $of->id]);

            return $of;
        });
    }

    /** @param  array{name: string, level: string, can: list<string>}  $about */
    public function saveTeam(string $service, ?string $id, array $about): void
    {
        DB::transaction(function () use ($service, $id, $about): void {
            AmbulanceService::query()->lockForUpdate()->findOrFail($service);

            if ($id !== null) {
                AmbulanceTeam::query()->where(['service_id' => $service, 'gone' => false])->findOrFail($id)->update($about);

                return;
            }

            AmbulanceTeam::query()->where(['service_id' => $service, 'gone' => false])->count() >= $this->rules->number('mostTeams') && throw new Refusal("At most {$this->rules->number('mostTeams')} teams.");
            AmbulanceTeam::create(['service_id' => $service, ...$about]);
        });
    }

    /** @param  'on'|'off'|'gone'  $to */
    public function turnTeam(string $service, string $id, string $to): void
    {
        $this->team($service, $id, function (AmbulanceTeam $t) use ($to): void {
            $to !== 'on' && $t->busy_for !== null && throw new Refusal('This team is on a trip. Finish that first.');
            // Whoever does not work is not followed.
            $t->update($to === 'on' ? ['on' => true] : ['on' => false, 'lat' => null, 'long' => null, 'spot_at' => null, 'gone' => $to === 'gone']);
            $to === 'gone' && AmbulancePerson::query()->where('team_id', $t->id)->update(['team_id' => null]);
        });
    }

    public function spot(string $service, string $id, float $lat, float $long): void
    {
        $this->team($service, $id, function (AmbulanceTeam $t) use ($lat, $long): void {
            $t->on || throw new Refusal('This team does not work now. First say that it works.');
            $t->update(['lat' => round($lat, 5), 'long' => round($long, 5), 'spot_at' => now()]);
        });
    }

    public function invite(AmbulanceService $service, Phone $phone, string $name, string $role, ?string $team): void
    {
        DB::transaction(function () use ($service, $phone, $name, $role, $team): void {
            AmbulanceService::query()->lockForUpdate()->findOrFail($service->id);
            $team === null || AmbulanceTeam::query()->where(['service_id' => $service->id, 'gone' => false])->findOrFail($team);
            $person = AmbulancePerson::query()->firstOrNew(['service_id' => $service->id, 'account_id' => Account::forPhone($phone)->id]);
            $person->exists && $person->state === 'active' && throw new Refusal('This person has access already. To change something, stop the access first.');
            ! $person->exists && AmbulancePerson::query()->where('service_id', $service->id)->count() >= $this->rules->number('mostPeople') && throw new Refusal("At most {$this->rules->number('mostPeople')} people.");
            $person->fill(['name' => $name, 'phone' => (string) $phone, 'role' => $role, 'team_id' => $role === 'crew' ? $team : null, 'state' => 'invited', 'invited_at' => now()])->save();
            $this->messenger->fromHq('ambulance_crew', ['name' => $name, 'days' => (string) $this->rules->number('invitationDays'), 'link' => route('sign-in')], (string) $phone, 'ambulance');
        });
    }

    public function stopPerson(AmbulancePerson $me, string $id): void
    {
        $id === $me->id && throw new Refusal('You cannot stop yourself. A colleague of the control room can.');
        AmbulancePerson::query()->where('service_id', $me->service_id)->findOrFail($id)->update(['state' => 'stopped', 'team_id' => null]);
    }

    /** "We come." The first one gets it, and only then reads who the patient is. */
    public function take(AmbulancePerson $me, string $ask, string $team, int $minutes): void
    {
        $this->work($me, $ask, 'open', function (AmbulanceAsk $a, AmbulanceService $s) use ($me, $team, $minutes): void {
            $a->state === 'asked' || throw new Refusal('Another service was faster, or it is not needed any more.');
            $t = $this->free($me->service_id, $team, $a);
            $a->update(['state' => 'taken', 'service_id' => $s->id, 'team_id' => $t->id, 'team_name' => $t->name, 'come_at' => now()->addMinutes($minutes)]);
            // A trip for another day does not hold the team now.
            $a->for_at === null && $t->update(['busy_for' => $a->id]);
            DB::table('ambulance_sends')->where(['ask_id' => $a->id, 'service_id' => $s->id])->update(['state' => 'taken']);
            DB::table('ambulance_sends')->where(['ask_id' => $a->id, 'state' => 'open'])->update(['state' => 'gone']);
            $this->step($a, 'taken', $me);
            $this->log->centre(null, 'ambulance.taken', ['number' => (string) $a->number, 'name' => $s->name], actor: "{$me->name}, from outside", patientId: $a->patient_id);
        });
    }

    public function no(AmbulancePerson $me, string $ask, string $why): void
    {
        $this->work($me, $ask, 'open', function (AmbulanceAsk $a) use ($me, $why): void {
            DB::table('ambulance_sends')->where(['ask_id' => $a->id, 'service_id' => $me->service_id])->update(['state' => 'no']);
            $this->step($a, 'no', $me, $this->rules->no[$why]);
        });
    }

    public function changeTeam(AmbulancePerson $me, string $ask, string $team, int $minutes): void
    {
        $this->work($me, $ask, 'taken', function (AmbulanceAsk $a) use ($me, $team, $minutes): void {
            in_array($a->state, ['taken', 'way'], true) || throw new Refusal('The team is with the patient already.');
            $t = $team === $a->team_id ? AmbulanceTeam::query()->findOrFail($team) : $this->free($me->service_id, $team, $a);
            AmbulanceTeam::query()->where('busy_for', $a->id)->update(['busy_for' => null]);
            $a->update(['team_id' => $t->id, 'team_name' => $t->name, 'come_at' => now()->addMinutes($minutes)]);
            ($a->for_at === null || $a->state === 'way') && $t->update(['busy_for' => $a->id]);
            $this->step($a, 'team', $me);
        });
    }

    /** On the way, there, gone with the patient, arrived. One after the other. */
    public function next(AmbulancePerson $me, string $ask, string $to): void
    {
        $this->work($me, $ask, 'taken', function (AmbulanceAsk $a) use ($me, $to): void {
            $a->state === $to && throw new Refusal('A colleague has tapped this already.');
            (self::NEXT[$a->state] ?? null) === $to || throw new Refusal('Something comes before this. Load the page again.');

            if ($to === 'way' && $a->team_id !== null) {
                $t = AmbulanceTeam::query()->lockForUpdate()->findOrFail($a->team_id);
                $t->busy_for !== null && $t->busy_for !== $a->id && throw new Refusal('This team is on another trip. Choose another team.');
                $t->update(['busy_for' => $a->id, 'on' => true]);
            }

            $a->update(['state' => $to]);
            $this->step($a, $to, $me);
        });
    }

    /** Before the patient is in the car. Then everybody who has not said no can take it. */
    public function giveBack(AmbulancePerson $me, string $ask, string $why): void
    {
        $this->work($me, $ask, 'taken', function (AmbulanceAsk $a, AmbulanceService $s, Centre $centre) use ($me, $why): void {
            in_array($a->state, ['taken', 'way', 'there'], true) || throw new Refusal('The patient is in the car. Bring the patient to a hospital first.');
            $a->update(['state' => 'asked', 'service_id' => null, 'team_id' => null, 'team_name' => null, 'come_at' => null]);
            AmbulanceTeam::query()->where('busy_for', $a->id)->update(['busy_for' => null]);
            DB::table('ambulance_sends')->where(['ask_id' => $a->id, 'service_id' => $me->service_id])->update(['state' => 'no']);
            // The others hear of it at once.
            $others = DB::table('ambulance_sends')->where(['ask_id' => $a->id, 'state' => 'gone'])->pluck('service_id');
            DB::table('ambulance_sends')->where(['ask_id' => $a->id, 'state' => 'gone'])->update(['state' => 'open']);
            $others->each(fn (mixed $id) => $this->desk->tell((string) $id, 'ambulance_asked', $centre));
            $this->step($a, 'back', $me, $this->rules->back[$why]);
            $this->log->centre(null, 'ambulance.back', ['number' => (string) $a->number], actor: "{$me->name}, from outside", patientId: $a->patient_id);
        });
    }

    public function say(AmbulancePerson $me, string $ask, string $words): void
    {
        $this->work($me, $ask, 'taken', fn (AmbulanceAsk $a) => $this->step($a, 'said', $me, $words));
    }

    /** Somebody with a name has taken over. In the same moment the page about the patient closes. */
    public function hand(AmbulancePerson $me, string $ask, string $name, string $job): void
    {
        $this->work($me, $ask, 'taken', function (AmbulanceAsk $a) use ($me, $name, $job): void {
            $a->state === 'arrived' || throw new Refusal('First say that you have arrived.');
            $a->update(['state' => 'handed', 'ended_at' => now()]);
            AmbulanceTeam::query()->where('busy_for', $a->id)->update(['busy_for' => null]);
            DB::table('ambulance_sends')->where('ask_id', $a->id)->update(['state' => 'ended']);
            $this->step($a, 'handed', $me, "{$name}, {$job}");
            $this->log->centre(null, 'ambulance.handed', ['number' => (string) $a->number, 'to' => $name], actor: "{$me->name}, from outside", patientId: $a->patient_id);
        });
    }

    /** Whoever opens the page of a patient is written down, once a day. */
    public function looked(AmbulanceAsk $a, AmbulancePerson $me): void
    {
        $today = AmbulanceStep::query()->where(['ask_id' => $a->id, 'kind' => 'read', 'service_id' => $me->service_id])->where('created_at', '>', now()->subDay())->get()->contains(fn (AmbulanceStep $s): bool => $s->by === $me->name);
        $today || $this->step($a, 'read', $me);
    }

    /**
     * Runs inside the centre, if the switch is on there. Null: it is closed.
     *
     * @template T
     *
     * @param  Closure(Centre): T  $work
     * @return T|true|null True: it was done and gave nothing back
     */
    public function inside(string $centreId, Closure $work): mixed
    {
        $centre = Centre::query()->where(['cell' => config()->string('platform.cell'), 'status' => 'active'])->find($centreId);

        return $centre === null || ! $this->desk->on($centre) ? null : $this->context->run($centre->id, fn (): mixed => $work($centre) ?? true);
    }

    /** May this service still work for the centre that is open? */
    public function linked(string $service): bool
    {
        return AmbulanceLink::query()->where(['state' => 'on', 'service_id' => $service])->exists();
    }

    /**
     * @param  'open'|'taken'  $state  How this service stands to it
     * @param  Closure(AmbulanceAsk, AmbulanceService, Centre): mixed  $work
     */
    private function work(AmbulancePerson $me, string $ask, string $state, Closure $work): void
    {
        $send = DB::table('ambulance_sends')->where(['ask_id' => $ask, 'service_id' => $me->service_id])->first() ?? abort(404);

        $this->inside((string) $send->for_centre_id, function (Centre $centre) use ($me, $ask, $state, $work): void {
            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["ambulance-asks:{$centre->id}"]);
            $this->linked($me->service_id) || abort(404);
            // Read again behind the lock: somebody else may have been faster.
            $now = DB::table('ambulance_sends')->where(['ask_id' => $ask, 'service_id' => $me->service_id])->value('state');
            $now === $state || throw new Refusal($state === 'open' ? 'Another service was faster, or it is not needed any more.' : 'This trip is not yours any more. Go back to the list.');
            $a = AmbulanceAsk::query()->findOrFail($ask);
            $me->room() || ($me->team_id !== null && $a->team_id === $me->team_id) || abort(404);
            $work($a, AmbulanceService::query()->findOrFail($me->service_id), $centre);
        }) ?? abort(404);
    }

    /** A team that works, is free, and can do it by what the service has ticked. */
    private function free(string $service, string $id, AmbulanceAsk $a): AmbulanceTeam
    {
        $t = AmbulanceTeam::query()->where(['service_id' => $service, 'gone' => false])->lockForUpdate()->findOrFail($id);
        $this->rules->able($a->level, $a->can, $t->level, $t->can) || throw new Refusal('This team cannot do what the patient needs.');
        $a->for_at !== null || $t->on || throw new Refusal('This team does not work now.');
        $a->for_at === null && $t->busy_for !== null && $t->busy_for !== $a->id && throw new Refusal('This team is on another trip.');

        return $t;
    }

    /** @param  Closure(AmbulanceTeam): void  $work */
    private function team(string $service, string $id, Closure $work): void
    {
        DB::transaction(fn () => $work(AmbulanceTeam::query()->where(['service_id' => $service, 'gone' => false])->lockForUpdate()->findOrFail($id)));
    }

    private function step(AmbulanceAsk $a, string $kind, AmbulancePerson $me, ?string $words = null): void
    {
        AmbulanceStep::create(['ask_id' => $a->id, 'kind' => $kind, 'side' => 'service', 'by' => $me->name, 'service_id' => $me->service_id, 'words' => $words]);
    }
}
