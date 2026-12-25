<?php

declare(strict_types=1);

namespace App\Booking;

use App\Activity\ActivityLog;
use App\Bills\Bill;
use App\Centres\StaffMember;
use App\Diary\Visit;
use App\Diary\Waiting;
use App\Patients\Patient;
use App\Patients\PatientBook;
use App\Refusal;
use App\Sharing\Share;
use App\Tenancy\CentreContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/** The desk looks at the ID of somebody who booked online, and says which file it is. */
final readonly class IdentityCheck
{
    public const int CODE_MINUTES = 15;

    public function __construct(private PatientBook $book, private ActivityLog $log, private CentreContext $context) {}

    /**
     * Files that may be the same person. The patient never hears of them.
     *
     * @return ?array{id: ?array{kind: string, number: string}, maybe: list<array<string, mixed>>}
     */
    public function open(Patient $patient): ?array
    {
        return $patient->unchecked ? ['id' => $patient->typed_id, 'maybe' => $this->book->maybeSame($patient)] : null;
    }

    /** A new person. The ID that was typed goes into the file, because somebody has looked at the paper. */
    public function isNew(Patient $patient, bool $idSeen, StaffMember $by): void
    {
        $this->must($patient);
        $this->book->confirm($patient, $idSeen ? $patient->typed_id : null, $by);
        CareLink::query()->where(['for_centre_id' => $this->context->requireCentreId(), 'patient_id' => $patient->id])->update(['checked_at' => now()]);
        $this->log->centre($by, 'patient.checked', ['person' => $patient->name()], patientId: $patient->id);
    }

    /** The person has a file already. The visits go there, and the new file is put away. */
    public function isSame(Patient $patient, string $fileId, StaffMember $by): Patient
    {
        $this->must($patient);
        $file = Patient::query()->where('unchecked', false)->whereKeyNot($patient->id)->findOrFail($fileId);

        if (Bill::query()->where('patient_id', $patient->id)->exists()) {
            throw new Refusal('This file has a bill already, so it cannot be put together with another one.');
        }

        try {
            DB::transaction(fn (): int => Visit::query()->where('patient_id', $patient->id)->update(['patient_id' => $file->id]));
        } catch (QueryException $e) {
            throw $e->getCode() === '23P01' ? new Refusal("{$file->name()} has another visit at the same time. Move or cancel one of them first.") : $e;
        }

        Waiting::query()->where('patient_id', $patient->id)->delete();
        CareLink::query()->where(['for_centre_id' => $this->context->requireCentreId(), 'patient_id' => $patient->id])->update(['patient_id' => $file->id, 'checked_at' => now()]);
        Share::query()->where(['for_centre_id' => $this->context->requireCentreId(), 'patient_id' => $patient->id])->whereIn('state', ['asked', 'ready', 'open'])->update(['state' => 'ended', 'code' => null, 'ends_at' => now()]);
        $patient->update(['merged_into' => $file->id, 'unchecked' => false, 'typed_id' => null]);
        $this->log->centre($by, 'patient.joined', ['person' => $file->name(), 'number' => (string) $patient->file_number, 'into' => (string) $file->file_number], patientId: $file->id);

        return $file;
    }

    /** For a patient at the desk who has a file and wants to see it in the app. */
    public function code(Patient $patient, StaffMember $by): string
    {
        if ($patient->unchecked) {
            throw new Refusal('First check who this is.');
        }

        $code = str_pad((string) random_int(0, 99_999_999), 8, '0', STR_PAD_LEFT);
        DB::table('connect_codes')->where('ends_at', '<', now())->orWhere('patient_id', $patient->id)->delete();
        DB::table('connect_codes')->insert(['fingerprint' => self::fingerprint($code), 'for_centre_id' => $this->context->requireCentreId(), 'patient_id' => $patient->id, 'ends_at' => now()->addMinutes(self::CODE_MINUTES)]);
        $this->log->centre($by, 'patient.code', ['person' => $patient->name()], patientId: $patient->id);

        return $code;
    }

    /** For example when the phone is lost, or a child does not live there any more. Own bookings stay visible. */
    public function endApp(Patient $patient, StaffMember $by): void
    {
        CareLink::query()->where(['for_centre_id' => $this->context->requireCentreId(), 'patient_id' => $patient->id])->update(['sees_all' => false]);
        DB::table('connect_codes')->where('patient_id', $patient->id)->delete();
        $this->log->centre($by, 'patient.app_ended', ['person' => $patient->name()], patientId: $patient->id);
    }

    public static function fingerprint(string $code): string
    {
        return hash_hmac('sha256', preg_replace('/\D/', '', $code) ?? '', config()->string('app.key'));
    }

    private function must(Patient $patient): void
    {
        if (! Patient::query()->lockForUpdate()->findOrFail($patient->id)->unchecked) {
            throw new Refusal('Somebody else has checked this person already.');
        }
    }
}
