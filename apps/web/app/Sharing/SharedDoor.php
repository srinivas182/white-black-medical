<?php

declare(strict_types=1);

namespace App\Sharing;

use App\Activity\ActivityLog;
use App\Booking\CareLink;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Identity\Account;
use App\Look\Looks;
use App\Messages\Messenger;
use App\Patients\Patient;
use App\Privacy\AccountEvents;
use App\Refusal;
use App\Tenancy\CentreContext;

/** The side of the centre: ask, and open with the code. Runs inside the centre. */
final readonly class SharedDoor
{
    public function __construct(private ActivityLog $log, private AccountEvents $events, private Messenger $messenger, private Looks $looks, private CentreContext $context, private ShareRules $rules) {}

    /** Only somebody who has connected this file can be asked in the app. */
    public function mayAsk(Patient $patient): bool
    {
        return $this->link($patient) !== null;
    }

    public function ask(Patient $patient, string $reason, Centre $centre, StaffMember $by): void
    {
        $link = $this->link($patient) ?? throw new Refusal('This patient has not connected your centre in the app. Ask in person for a code.');
        $file = Share::query()->where(['for_centre_id' => $centre->id, 'patient_id' => $patient->id]);

        if ((clone $file)->whereIn('state', ['asked', 'refused'])->where('created_at', '>', now()->subHours(Share::QUESTION_HOURS))->exists()) {
            throw new Refusal('You asked today already. Ask again tomorrow, or talk to the patient.');
        }

        (clone $file)->where('state', 'asked')->update(['state' => 'ended']);
        $account = Account::query()->findOrFail($link->person->account_id);
        $share = Share::create(['account_id' => $account->id, 'person_id' => $link->person_id, 'for_centre_id' => $centre->id, 'patient_id' => $patient->id, 'state' => 'asked', 'asked_by' => $by->name, 'reason' => $reason]);
        $this->log->centre($by, 'passport.asked', ['person' => $patient->name()], patientId: $patient->id);
        $this->messenger->fromHq('passport_asked', ['centre' => $this->looks->of($centre)->name(), 'link' => route('me.share')], $account->phone, "share:{$share->id}");
    }

    public function open(Patient $patient, string $code, string $known, Centre $centre, StaffMember $by): Share
    {
        if ($patient->unchecked) {
            throw new Refusal('First check who this is.');
        }

        $share = Share::query()->with('person')->where('code', Sharing::fingerprint($code))->lockForUpdate()->first();

        // One answer for all: a wrong code must not tell anything about somebody else.
        if ($share === null || $share->now() !== 'ready' || $share->person->birth_date !== $patient->birth_date || ! in_array($share->for_centre_id, [null, $centre->id], true) || ! in_array($share->patient_id, [null, $patient->id], true)) {
            throw new Refusal("This code does not fit. It works once, for {$this->rules->minutes} minutes, and the birth date in your file must be right.");
        }

        Share::query()->where(['for_centre_id' => $centre->id, 'patient_id' => $patient->id, 'state' => 'open'])->update(['state' => 'ended', 'ends_at' => now()]);
        $share->update(['state' => 'open', 'code' => null, 'for_centre_id' => $centre->id, 'patient_id' => $patient->id, 'opened_by' => $by->name, 'known_by' => $known, 'opened_at' => now(), 'ends_at' => now()->addHours((int) $share->hours)]);
        $account = Account::query()->findOrFail($share->account_id);
        $name = $this->looks->of($centre)->name();
        $this->events->add($account, 'share_opened', ['person' => $share->person->first_name, 'centre' => $name, 'by' => $by->name]);
        $this->log->centre($by, 'passport.opened', ['person' => $patient->name(), 'how' => $this->rules->known[$known], 'long' => $this->rules->hours[(int) $share->hours]], patientId: $patient->id);
        // When somebody else took the code, the patient hears of it now.
        $this->messenger->fromHq('passport_opened', ['centre' => $name, 'link' => route('me.share')], $account->phone, "share:{$share->id}");

        return $share;
    }

    public function current(Patient $patient, Centre $centre): ?Share
    {
        return Share::query()->with('person')->where(['for_centre_id' => $centre->id, 'patient_id' => $patient->id, 'state' => 'open'])->where('ends_at', '>', now())->latest('opened_at')->first();
    }

    /** Null: nobody asked in the last day. */
    public function asked(Patient $patient, Centre $centre): ?string
    {
        return Share::query()->where(['for_centre_id' => $centre->id, 'patient_id' => $patient->id])->where('created_at', '>', now()->subHours(Share::QUESTION_HOURS))->whereIn('state', ['asked', 'ready', 'refused'])->latest()->first()?->state;
    }

    /** Several looks within ten minutes are one line, for the patient and in the log of the centre. */
    public function looked(Share $share, Patient $patient, StaffMember $by): void
    {
        $share->looks()->where('staff_member_id', $by->id)->where('created_at', '>', now()->subMinutes(10))->exists() || Look::create(['share_id' => $share->id, 'staff_member_id' => $by->id, 'name' => $by->name]);
        $this->log->centreOnce($by, 'passport.read', ['person' => $patient->name()], $patient->id);
    }

    /** The own account first, then a parent of a young child. Never a parent for a child who can have secrets. */
    private function link(Patient $patient): ?CareLink
    {
        return CareLink::query()->with('person')->where(['for_centre_id' => $this->context->requireCentreId(), 'patient_id' => $patient->id])->oldest()->get()
            ->reject(fn (CareLink $l): bool => $l->person->keepsSecrets())->sortBy(fn (CareLink $l): int => $l->person->relation === 'self' ? 0 : 1)->first();
    }
}
