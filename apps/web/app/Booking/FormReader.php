<?php

declare(strict_types=1);

namespace App\Booking;

use App\Access\Ability;
use App\Activity\Activity;
use App\Activity\ActivityLog;
use App\Centres\StaffMember;
use App\Diary\Visit;

/** What the patient wrote before the visit. The desk sees that it is there, the care team reads it. */
final readonly class FormReader
{
    public function __construct(private ActivityLog $log) {}

    /** @return array{filled: bool, health: ?array{medicines: string, allergies: string, more: string}} */
    public function read(Visit $visit, StaffMember $by): array
    {
        $form = VisitForm::query()->where('visit_id', $visit->id)->first();

        if ($form === null || ! $by->may(Ability::ReadVisitForms)) {
            return ['filled' => $form !== null, 'health' => null];
        }

        if (! Activity::query()->where(['patient_id' => $visit->patient_id, 'staff_member_id' => $by->id, 'action' => 'patient.form_read'])->where('created_at', '>', now()->subMinutes(10))->exists()) {
            $this->log->centre($by, 'patient.form_read', ['person' => $visit->patient->name()], patientId: $visit->patient_id);
        }

        return ['filled' => true, 'health' => $form->health];
    }
}
