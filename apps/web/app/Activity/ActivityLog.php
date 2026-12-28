<?php

declare(strict_types=1);

namespace App\Activity;

use App\Centres\MenuNumbers;
use App\Centres\StaffMember;
use App\Identity\HqMember;
use Illuminate\Support\Facades\DB;

final class ActivityLog
{
    /** @param  array<string, string>  $details */
    public function centre(?StaffMember $by, string $action, array $details = [], string $actor = 'Black and White Medicals', ?string $patientId = null): void
    {
        // A line in the log changes no number in the menu, see MenuNumbers.
        MenuNumbers::quietly(fn () => Activity::create([
            'staff_member_id' => $by?->id,
            'patient_id' => $patientId,
            'actor' => $by !== null ? $by->name : $actor,
            'action' => $action,
            'details' => $details,
        ]));
    }

    /**
     * For reading: several looks within ten minutes are one line.
     *
     * @param  array<string, string>  $details
     */
    public function centreOnce(StaffMember $by, string $action, array $details, string $patientId): void
    {
        $justNow = Activity::query()->where(['patient_id' => $patientId, 'staff_member_id' => $by->id, 'action' => $action])->where('created_at', '>', now()->subMinutes(10))->exists();
        $justNow || $this->centre($by, $action, $details, patientId: $patientId);
    }

    /** @param  array<string, string>  $details */
    public function hq(HqMember $by, string $action, array $details = []): void
    {
        DB::table('hq_activities')->insert([
            'hq_member_id' => $by->id,
            'actor' => $by->name,
            'action' => $action,
            'details' => json_encode($details, JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);
    }
}
