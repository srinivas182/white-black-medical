<?php

declare(strict_types=1);

namespace App\Calls;

use App\Activity\ActivityLog;
use App\Booking\CareLink;
use App\Booking\IdentityCheck;
use App\Booking\VisitForm;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Diary\Diary;
use App\Diary\Visit;
use App\Diary\VisitState;
use App\Look\Looks;
use App\Messages\Messenger;
use App\Patients\PatientBook;
use App\Refusal;
use Illuminate\Support\Carbon;

/** The online visit on the side of the doctor or nurse, for website and app. */
final readonly class CareRoom
{
    public function __construct(private RoomRules $rules, private CallRoom $room, private Diary $diary, private ActivityLog $log, private Messenger $messenger, private Looks $looks, private IdentityCheck $check, private PatientBook $patients, private Interpreters $interpreters) {}

    public function visit(string $id): Visit
    {
        $visit = Visit::query()->with(['service', 'person', 'patient'])->findOrFail($id);
        abort_unless(RoomRules::isOnline($visit), 404);

        return $visit;
    }

    /** @return array<string, mixed> */
    public function page(Visit $visit, Centre $centre, StaffMember $me): array
    {
        $call = $this->room->find($visit);
        $country = Country::of($centre->country);
        $state = $this->state($visit, $call);
        $time = fn (?Carbon $t): ?string => $t?->copy()->setTimezone($country->timezone)->format('H:i');

        if ($call !== null && in_array($state, ['waits', 'open'], true)) {
            $call->update(['staff_seen_at' => now()]);
        }

        $this->log->centreOnce($me, 'online.opened', ['person' => $visit->patient->name()], $visit->patient_id);

        return [
            'visit' => $visit->id, 'state' => $state, 'lines' => $this->room->lines($call, true, $country), 'calls' => $this->room->canCall(), 'want' => $call?->want, 'ended' => $call?->ended,
            'opens' => (string) $time($visit->starts_at->copy()->subMinutes($this->rules->number('opensMinutes'))),
            'patient' => ['id' => $visit->patient_id, 'name' => $visit->patient->name(), 'age' => (int) Carbon::parse($visit->patient->birth_date)->diffInYears($country->today()), 'birthDate' => $visit->patient->birth_date, 'unchecked' => $visit->patient->unchecked, 'phone' => $visit->patient->phone, 'reach' => $call?->reach],
            'there' => Call::there($call?->patient_seen_at), 'came' => $time($call?->came_at), 'waited' => $call?->came_at === null ? null : (int) $call->came_at->diffInMinutes($call->admitted_at ?? now()),
            'place' => $call?->place, 'known' => $call?->known, 'linked' => $this->link($visit) !== null, 'invited' => $time($call?->invited_at), 'used' => $call?->used, 'doctor' => $this->room->host($visit, $call), 'mine' => $visit->staff_member_id === $me->id,
            'interpreter' => $this->interpreters->shown($call), 'mayInterpret' => $this->interpreters->on($centre) && $this->room->canCall() && $call !== null && $call->want !== 'chat' && in_array($state, ['waits', 'open'], true),
            'service' => $visit->service->name, 'time' => (string) $time($visit->starts_at), 'mayWrite' => in_array($state, ['waits', 'open'], true), 'told' => VisitForm::query()->where('visit_id', $visit->id)->first()?->health,
        ];
    }

    /** The doctor opens the door. Only now can both sides go into the call. */
    public function admit(Visit $visit, Centre $centre, StaffMember $by): void
    {
        $call = $this->room->of($visit);

        if ($call->ended_at !== null || ! $this->rules->isOpen($visit)) {
            throw new Refusal('This visit is over.');
        }

        if ($call->agreed_at === null) {
            throw new Refusal('The patient is not in the waiting room yet. Send the link or call.');
        }

        if ($call->admitted_at !== null) {
            return;
        }

        $visit->state === VisitState::Arrived && $this->diary->step($visit, VisitState::Inside, $centre, $by);
        $call->update(['admitted_at' => now(), 'admitted_by' => $by->id, 'staff_seen_at' => now()]);
        $this->log->centre($by, 'online.admitted', ['person' => $visit->patient->name()], patientId: $visit->patient_id);
    }

    public function say(Visit $visit, string $words, ?string $picture, string $key, StaffMember $by): void
    {
        $this->room->say($this->room->of($visit), $words, $picture, $key, $by);
    }

    /**
     * @param  array{ended: string, known: ?string, used: ?string}  $said
     * @return bool The file is still not checked, because there may be another one of this person
     */
    public function finish(Visit $visit, array $said, Centre $centre, StaffMember $by): bool
    {
        $call = $this->room->of($visit);

        if (! $call->isRunning()) {
            throw new Refusal($call->ended_at === null ? 'The room was never opened.' : 'Somebody else has finished this visit.');
        }

        $known = $said['known'] ?? $call->known ?? ($said['ended'] === 'broken' ? null : throw new Refusal('Say how you know who this is.'));
        $used = $said['used'] ?? $call->used ?? ($call->lines()->exists() ? 'chat' : 'phone');
        $call->update(['ended' => $said['ended'], 'ended_at' => now(), 'ended_by' => $by->id, 'known' => $known, 'known_by' => $known === null ? null : ($call->known === $known ? $call->known_by : $by->id), 'used' => $used]);
        $this->room->close($call);

        $now = Visit::query()->findOrFail($visit->id);
        $now->state === VisitState::Inside && $this->diary->step($now, VisitState::Done, $centre, $by);
        $this->log->centre($by, 'online.ended', ['person' => $visit->patient->name(), 'way' => $this->rules->title('ways', $used), 'end' => $this->rules->title('ends', $said['ended'])], patientId: $visit->patient_id);

        if (! $visit->patient->unchecked) {
            return false;
        }

        // The doctor has held the ID next to the face. With a possible double the desk decides.
        if ($known === 'id' && $this->patients->maybeSame($visit->patient) === []) {
            $this->check->isNew($visit->patient, true, $by);

            return false;
        }

        return true;
    }

    public function invite(Visit $visit, Centre $centre, ?StaffMember $by): void
    {
        $link = $this->link($visit) ?? throw new Refusal('This patient has no app here yet. Give a code from the file, or call.');

        if (! in_array($visit->state, [VisitState::Booked, VisitState::Arrived, VisitState::Inside], true)) {
            throw new Refusal('This visit is over.');
        }

        $call = $this->room->of($visit);

        if ($by !== null && $call->invited_at?->gt(now()->subMinutes(2))) {
            throw new Refusal('The link was sent just now. Give it a moment.');
        }

        // Our own numbers only. Whoever finds the message still has to sign in.
        $this->messenger->toPatient('online_ready', ['centre' => $this->looks->of($centre)->name(), 'time' => $this->diary->when($visit, $centre)['time'], 'link' => route('me.online', [$link->id, $visit->id])], $visit->patient);
        $call->update(['invited_at' => now()]);
        $by === null || $this->log->centre($by, 'online.invited', ['person' => $visit->patient->name()], patientId: $visit->patient_id);
    }

    /** An account that can open this visit. */
    public function link(Visit $visit): ?CareLink
    {
        return CareLink::query()->with('person')->where('patient_id', $visit->patient_id)->oldest()->get()->first(fn (CareLink $l): bool => $l->id === $visit->link_id || $l->seesAll());
    }

    /** @return 'early'|'ask'|'waits'|'open'|'over'|'closed' */
    private function state(Visit $visit, ?Call $call): string
    {
        return match (true) {
            $call?->ended_at !== null, $visit->state === VisitState::Done => 'over',
            in_array($visit->state, [VisitState::Cancelled, VisitState::Missed], true) => 'closed',
            $call?->admitted_at !== null => 'open',
            $call?->agreed_at !== null => 'waits',
            $visit->starts_at->copy()->subMinutes($this->rules->number('opensMinutes'))->isFuture() => 'early',
            $this->rules->isOpen($visit) => 'ask',
            default => 'closed',
        };
    }
}
