<?php

declare(strict_types=1);

namespace App\Collecting;

use App\Access\Ability;
use App\Booking\BookingSettings;
use App\Care\CareBook;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Lab\LabBook;
use App\Lab\LabSample;
use App\Look\Looks;
use App\Messages\Messenger;
use App\Patients\Patient;
use App\Refusal;
use App\Updates\Updates;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Visits for samples: planned, on the way, at the door, taken or not. Who the patient is and what stands on the tube is
 * asked by LabBook, there as here. A message never says what it is about.
 */
final readonly class PickupDesk
{
    public const string UPDATE = 'outside-samples';

    public function __construct(private CollectRules $rules, private Updates $updates, private Messenger $messenger, private Looks $looks) {}

    public function on(Centre $centre): bool
    {
        return $this->updates->has(self::UPDATE, $centre) && $this->updates->has(LabBook::UPDATE, $centre);
    }

    /**
     * @param  array{who: string, day: string, from: string, until: string, address: string, careful: string, key: string}  $said
     * @return bool Was the patient told by a message?
     */
    public function plan(Patient $patient, array $said, bool $tell, Centre $centre, StaffMember $me): bool
    {
        $made = DB::transaction(function () use ($patient, $said, $centre, $me): ?Pickup {
            Patient::query()->whereKey($patient->id)->lockForUpdate()->firstOrFail();

            if (Pickup::query()->where('key', $said['key'])->exists()) {
                return null;
            }

            $files = CareBook::files($patient);
            $this->tubes($patient) === 0 && throw new Refusal('Nothing has to be taken from this patient. Order the tests first.');
            Pickup::query()->whereIn('patient_id', $files)->whereIn('state', Pickup::OPEN)->exists() && throw new Refusal("Somebody goes to {$patient->first_name} already. Change that visit.");
            $who = $this->collector($said['who']);
            $this->window($said, $centre);
            $p = Pickup::create(['patient_id' => $patient->id, 'staff_member_id' => $who->id, 'day' => $said['day'], 'from' => $said['from'], 'until' => $said['until'], 'about' => ['address' => $said['address'], 'careful' => $said['careful']], 'made_by' => $me->id, 'key' => $said['key']]);
            $this->line($p, "Planned for {$this->when($p)}, {$who->name}", $me->name);

            return $p;
        });

        return $made !== null && $tell && $this->tell('pickup_planned', $made, $centre, ['day' => Carbon::parse($made->day)->format('j F'), 'time' => "{$made->from} and {$made->until}"]);
    }

    /** @param  array{who: string, day: string, from: string, until: string}  $said */
    public function move(string $id, array $said, bool $tell, Centre $centre, StaffMember $me): bool
    {
        $p = DB::transaction(function () use ($id, $said, $centre, $me): Pickup {
            $p = $this->open($id);
            $p->state === 'plan' || throw new Refusal('Somebody is on the way already. Call the colleague.');
            $who = $this->collector($said['who']);
            $this->window($said, $centre);
            $p->update(['staff_member_id' => $who->id, 'day' => $said['day'], 'from' => $said['from'], 'until' => $said['until'], 'wish' => null]);
            $this->line($p, "Changed to {$this->when($p)}, {$who->name}", $me->name);

            return $p;
        });

        return $tell && $this->tell('pickup_planned', $p, $centre, ['day' => Carbon::parse($p->day)->format('j F'), 'time' => "{$p->from} and {$p->until}"]);
    }

    public function off(string $id, string $why, StaffMember $me): void
    {
        DB::transaction(function () use ($id, $why, $me): void {
            $p = $this->open($id);
            $p->update(['state' => 'off', 'why' => $why, 'ended_at' => now()]);
            $this->line($p, "Cancelled. {$why}", $me->name);
        });
    }

    /** On the way: the patient gets a message with the name of who comes. So nobody opens the door to a stranger. */
    public function leave(string $id, Centre $centre, StaffMember $me): bool
    {
        $p = DB::transaction(function () use ($id, $centre, $me): ?Pickup {
            $p = $this->mine($id, $me);

            if ($p->state !== 'plan') {
                return null;
            }

            $p->day === Country::of($centre->country)->today()->toDateString() || throw new Refusal('This visit is not for today.');
            Pickup::query()->where('staff_member_id', $me->id)->whereKeyNot($p->id)->whereIn('state', ['way', 'door'])->exists() && throw new Refusal('You are on the way to somebody else. Finish there first.');
            $p->update(['state' => 'way', 'way_at' => now()]);
            $this->line($p, 'On the way', $me->name);

            return $p;
        });

        return $p !== null && $this->tell('pickup_way', $p, $centre, ['name' => $me->name]);
    }

    public function arrive(string $id, Centre $centre, StaffMember $me): void
    {
        DB::transaction(function () use ($id, $centre, $me): void {
            $p = $this->mine($id, $me);

            if ($p->state === 'door') {
                return;
            }

            $now = now()->setTimezone(Country::of($centre->country)->timezone);
            $p->day === $now->toDateString() || throw new Refusal('This visit is not for today.');
            $p->update(['state' => 'door', 'way_at' => $p->way_at ?? now(), 'door_at' => now(), 'in_time' => $now->format('H:i') >= $p->from && $now->format('H:i') <= $p->until]);
            $this->line($p, 'At the door', $me->name);
        });
    }

    /**
     * @param  'done'|'away'|'no'|'cannot'  $how
     * @param  string  $why  Needed when something is still missing
     */
    public function end(string $id, string $how, string $why, StaffMember $me): void
    {
        DB::transaction(function () use ($id, $how, $why, $me): void {
            $p = $this->mine($id, $me);
            $p->door_at === null && throw new Refusal('First say that you are at the door.');
            $patient = Patient::query()->withoutGlobalScope('real')->findOrFail($p->patient_id);
            $taken = LabSample::query()->whereIn('patient_id', CareBook::files($patient))->where('taken_by', $me->id)->where('taken_at', '>=', $p->door_at)->count();
            $left = $this->tubes($patient);
            $how === 'done' && $taken === 0 && throw new Refusal('No tube was taken yet. Take the samples first, or say why it did not work.');
            $how !== 'done' && $taken > 0 && throw new Refusal('You took samples here. So say that it is done, and why something is missing.');
            ($how === 'cannot' || ($how === 'done' && $left > 0)) && mb_strlen($why) < 3 && throw ValidationException::withMessages(['why' => $how === 'done' ? "{$left} ".($left === 1 ? 'tube is' : 'tubes are').' not taken. Write why.' : 'Write why.']);
            $p->update(['state' => $how, 'tubes' => $taken, 'why' => $why === '' ? null : $why, 'ended_at' => now()]);
            $this->line($p, $this->rules->states[$how].($how === 'done' ? ": {$taken} ".($taken === 1 ? 'tube' : 'tubes') : '').($why === '' ? '' : ". {$why}"), $me->name);
        });
    }

    /**
     * From the account of the patient. The visit stays until a person has changed it.
     *
     * @param  list<string>  $files
     */
    public function wish(string $id, array $files, string $words): void
    {
        DB::transaction(function () use ($id, $files, $words): void {
            $p = Pickup::query()->whereIn('patient_id', $files)->lockForUpdate()->findOrFail($id);
            $p->state === 'plan' || throw new Refusal('Somebody is on the way already. Please call us.');
            $p->update(['wish' => $words]);
            $this->line($p, "The patient asks for another time. {$words}", 'Patient');
        });
    }

    /** How many tubes wait to be taken. */
    public function tubes(Patient $patient): int
    {
        return LabSample::query()->whereIn('patient_id', CareBook::files($patient))->whereIn('state', ['wait', 'label'])->count();
    }

    /** @param  array<string, string>  $more */
    private function tell(string $template, Pickup $p, Centre $centre, array $more): bool
    {
        $patient = Patient::query()->withoutGlobalScope('real')->findOrFail($p->patient_id);
        $phone = (string) BookingSettings::current()->phone;

        // A visit stands also when no message can go out. The page then says: call.
        if ($patient->phone === null || $patient->messages === 'stop' || $phone === '') {
            return false;
        }

        $this->messenger->toPatient($template, ['centre' => $this->looks->of($centre)->messageName(), 'number' => $phone, ...$more], $patient);

        return true;
    }

    private function collector(string $id): StaffMember
    {
        $who = StaffMember::query()->where('status', 'active')->findOrFail($id);

        return $who->may(Ability::TakeSamples) ? $who : throw new Refusal('This colleague does not take samples.');
    }

    /** @param  array<string, string>  $said */
    private function window(array $said, Centre $centre): void
    {
        $country = Country::of($centre->country);
        $today = $country->today();
        ($said['day'] < $today->toDateString() || $said['day'] > $today->copy()->addDays($this->rules->number('aheadDays'))->toDateString()) && throw ValidationException::withMessages(['day' => "Choose a day within {$this->rules->number('aheadDays')} days."]);
        $hours = (Carbon::parse("2000-01-01 {$said['from']}")->diffInMinutes(Carbon::parse("2000-01-01 {$said['until']}"), false)) / 60;
        ($hours <= 0 || $hours > $this->rules->number('mostHours')) && throw ValidationException::withMessages(['until' => "At most {$this->rules->number('mostHours')} hours. Nobody can wait a whole day."]);
        $said['day'] === $today->toDateString() && $said['until'] <= now()->setTimezone($country->timezone)->format('H:i') && throw ValidationException::withMessages(['until' => 'This time is over.']);
    }

    private function when(Pickup $p): string
    {
        return Carbon::parse($p->day)->format('j F Y').", {$p->from} to {$p->until}";
    }

    private function mine(string $id, StaffMember $me): Pickup
    {
        $p = $this->open($id);

        return $p->staff_member_id === $me->id ? $p : throw new Refusal('This visit is not yours any more. Look at the list again.');
    }

    private function open(string $id): Pickup
    {
        $p = Pickup::query()->lockForUpdate()->findOrFail($id);

        return in_array($p->state, Pickup::OPEN, true) ? $p : throw new Refusal('This visit is over already.');
    }

    private function line(Pickup $p, string $words, string $actor): void
    {
        PickupLine::create(['pickup_id' => $p->id, 'words' => $words, 'actor' => $actor]);
    }
}
