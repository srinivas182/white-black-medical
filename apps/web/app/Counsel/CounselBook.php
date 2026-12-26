<?php

declare(strict_types=1);

namespace App\Counsel;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Care\CareBook;
use App\Care\WhoSaidYes;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Patients\Patient;
use App\Refusal;
use App\Specialists\PeopleCareRules;
use Illuminate\Validation\ValidationException;

/** Talks with a counsellor. Every write runs inside ExtraLock::inside(), except to begin. The computer never reads a note. */
final readonly class CounselBook
{
    public const string UPDATE = 'counsel';

    public function __construct(private PeopleCareRules $rules, private ActivityLog $log) {}

    /** @param  array{by: string, because: string}  $agreed */
    public function begin(Patient $patient, array $agreed, string $key, Country $country, StaffMember $me): CounselRoom
    {
        $first = CounselRoom::query()->where('key', $key)->first();

        if ($first !== null) {
            return $first;
        }

        $patient->unchecked && throw new Refusal('First check who this is.');
        Patient::query()->whereKey($patient->id)->lockForUpdate()->firstOrFail();
        CounselRoom::query()->whereIn('patient_id', CareBook::files($patient))->where(['counsellor_id' => $me->id, 'state' => 'on'])->exists() && throw new Refusal("{$patient->first_name} has a private file with you already.");
        WhoSaidYes::check($patient, $agreed, $country->today()->toDateString());
        $room = CounselRoom::create(['patient_id' => $patient->id, 'counsellor_id' => $me->id, 'state' => 'on', 'agreed' => $agreed, 'key' => $key]);
        $this->said('counsel.began', $room, $me);

        return $room;
    }

    /** @param  array<string, string>  $body */
    public function talk(CounselRoom $room, string $day, array $body, ?string $next, ?string $corrects, string $why, string $key, Country $country, StaffMember $me): void
    {
        $now = $this->mine($room, $me);

        if (CounselNote::query()->where('key', $key)->exists()) {
            return;
        }

        $day > $country->today()->toDateString() && throw ValidationException::withMessages(['day' => 'This day has not come yet.']);

        if ($corrects !== null) {
            $old = CounselNote::query()->where(['room_id' => $now->id, 'kind' => 'talk'])->findOrFail($corrects);
            $old->written_by === $me->id || throw new Refusal('Only who wrote it can correct it.');
            CounselNote::query()->where('corrects_id', $old->id)->exists() && throw new Refusal('There is a newer version. Open the page again.');
        }

        $corrects === null && $this->needsDay($now, $next);
        CounselNote::create(['patient_id' => $now->patient_id, 'room_id' => $now->id, 'kind' => 'talk', 'day' => $day, 'body' => $body, 'written_by' => $me->id, 'corrects_id' => $corrects, 'why' => $corrects === null ? null : $why, 'key' => $key]);
        $corrects === null && $now->update(['contact_on' => $this->next($next, $country)]);
        $this->said('counsel.talked', $now, $me);
    }

    /** A call or a meeting between two talks. */
    public function contact(CounselRoom $room, string $how, string $words, ?string $next, string $key, Country $country, StaffMember $me): void
    {
        $now = $this->mine($room, $me);

        if (CounselNote::query()->where('key', $key)->exists()) {
            return;
        }

        // Nobody was reached: then the next try has a day.
        $how === 'not' && $next === null && throw ValidationException::withMessages(['next' => 'Choose the day of the next try.']);
        $this->needsDay($now, $next);
        CounselNote::create(['patient_id' => $now->patient_id, 'room_id' => $now->id, 'kind' => 'contact', 'day' => $country->today()->toDateString(), 'body' => ['how' => $how, 'words' => $words], 'written_by' => $me->id, 'key' => $key]);
        $now->update(['contact_on' => $this->next($next, $country)]);
        $this->said('counsel.talked', $now, $me);
    }

    /**
     * @param  array{helps: string, agreed: string, worse: string, people: list<array{name: string, phone: string}>}  $body
     * @param  ?bool  $yes  Null: only the counsellor reads it. True: the patient lets the care team read it. False: shared without a yes
     */
    public function safety(CounselRoom $room, array $body, string $contact, ?bool $yes, string $because, string $key, Country $country, StaffMember $me): void
    {
        $now = $this->mine($room, $me);

        if (CounselSafety::query()->where('key', $key)->exists()) {
            return;
        }

        $contact = (string) $this->next($contact, $country);
        $plan = CounselSafety::create(['patient_id' => $now->patient_id, 'room_id' => $now->id, 'body' => [...$body, 'contact' => $contact], 'team' => $yes !== null, 'because' => $yes === false ? $because : '', 'made_by' => $me->id, 'key' => $key]);
        $now->update(['safety_id' => $plan->id, 'contact_on' => $contact]);
        $this->said($yes === false ? 'counsel.shared_without' : ($yes ? 'counsel.shared' : 'counsel.safety'), $now, $me);
    }

    public function letIn(CounselRoom $room, string $who, string $until, string $yes, Country $country, StaffMember $me): void
    {
        $now = $this->mine($room, $me);
        $guest = StaffMember::query()->where('status', 'active')->findOrFail($who);
        $guest->id !== $me->id && $guest->may(Ability::ReadNotes) || throw new Refusal('This colleague gives no care here.');
        $last = $country->today()->addDays((int) $this->rules->counsel['longestDoorDays'])->toDateString();
        ($until < $country->today()->toDateString() || $until > $last) && throw ValidationException::withMessages(['until' => "Choose a day within {$this->rules->counsel['longestDoorDays']} days."]);
        CounselDoor::query()->where(['room_id' => $now->id, 'staff_member_id' => $guest->id])->whereNull('closed_at')->update(['closed_at' => now()]);
        CounselDoor::create(['room_id' => $now->id, 'staff_member_id' => $guest->id, 'until_on' => $until, 'yes' => $yes, 'opened_by' => $me->id]);
        $this->said('counsel.let_in', $now, $me, ['colleague' => $guest->name]);
    }

    public function shut(CounselRoom $room, string $door, StaffMember $me): void
    {
        $now = $this->mine($room, $me);
        $old = CounselDoor::query()->where('room_id', $now->id)->whereNull('closed_at')->findOrFail($door);
        $old->update(['closed_at' => now()]);
        $this->said('counsel.shut_out', $now, $me, ['colleague' => (string) StaffMember::query()->whereKey($old->staff_member_id)->value('name')]);
    }

    /** The patient goes on with another counsellor, who then reads everything. This one reads nothing any more. */
    public function handOver(CounselRoom $room, string $to, StaffMember $me): void
    {
        $now = $this->mine($room, $me);
        $next = StaffMember::query()->where('status', 'active')->findOrFail($to);
        $next->id !== $me->id && $next->may(Ability::Counsel) || throw new Refusal('This colleague is no counsellor here.');
        CounselRoom::query()->where(['patient_id' => $now->patient_id, 'counsellor_id' => $next->id, 'state' => 'on'])->exists() && throw new Refusal("{$next->name} has an own private file for this patient. End one of the two first.");
        CounselDoor::query()->where('room_id', $now->id)->whereNull('closed_at')->update(['closed_at' => now()]);
        $now->update(['counsellor_id' => $next->id, 'contact_on' => $now->contact_on ?? now()->addDays(7)->toDateString()]);
        $this->said('counsel.handed_over', $now, $me, ['colleague' => $next->name]);
    }

    public function end(CounselRoom $room, StaffMember $me): void
    {
        $now = $this->mine($room, $me);
        CounselDoor::query()->where('room_id', $now->id)->whereNull('closed_at')->update(['closed_at' => now()]);
        $now->update(['state' => 'ended', 'ended_at' => now(), 'contact_on' => null, 'safety_id' => null]);
        $this->said('counsel.ended', $now, $me);
    }

    /** Who looks, stands there for the counsellor. Once in ten minutes is enough. */
    public function looked(CounselRoom $room, StaffMember $me): void
    {
        CounselLook::query()->where(['room_id' => $room->id, 'staff_member_id' => $me->id])->where('created_at', '>', now()->subMinutes(10))->exists() || CounselLook::create(['room_id' => $room->id, 'staff_member_id' => $me->id]);
        $this->log->centreOnce($me, 'counsel.read', ['person' => $room->patient->name()], $room->patient_id);
    }

    private function mine(CounselRoom $room, StaffMember $me): CounselRoom
    {
        $now = CounselRoom::query()->with('patient')->lockForUpdate()->findOrFail($room->id);
        $now->counsellor_id === $me->id || throw new Refusal('Only the counsellor of this patient can write here.');

        return $now->state === 'on' ? $now : throw new Refusal('This file is closed.');
    }

    /** While a safety plan counts, nobody is left without a next day. */
    private function needsDay(CounselRoom $room, ?string $next): void
    {
        $room->safety_id !== null && $next === null && throw ValidationException::withMessages(['next' => 'There is a safety plan. Choose the day of the next contact.']);
    }

    private function next(?string $day, Country $country): ?string
    {
        $today = $country->today();
        $day !== null && ($day < $today->toDateString() || $day > $today->copy()->addYear()->toDateString()) && throw ValidationException::withMessages(['next' => 'Choose a day from today on, within a year.', 'contact' => 'Choose a day from today on, within a year.']);

        return $day;
    }

    /**
     * The log is read by the owner too. It says that something happened, never what.
     *
     * @param  array<string, string>  $more
     */
    private function said(string $what, CounselRoom $room, StaffMember $me, array $more = []): void
    {
        $this->log->centre($me, $what, ['person' => $room->patient->name(), ...$more], patientId: $room->patient_id);
    }
}
