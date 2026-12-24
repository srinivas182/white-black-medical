<?php

declare(strict_types=1);

namespace App\Patients;

/** What reception types. Checked by PatientRequest. */
final readonly class PatientDetails
{
    /** @param  ?array{scheme: string, plan: string, member: string, dependant: string}  $medicalAid */
    public function __construct(
        public string $firstName,
        public string $lastName,
        public string $birthDate,
        public string $sex,
        public string $idKind,
        public ?string $idNumber,
        public ?string $phone,
        public string $payer,
        public ?array $medicalAid,
        /** May we send reminders? yes or no. Null: not asked now, so the old answer stays. */
        public ?string $messages = null,
    ) {}
}
