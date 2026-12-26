<?php

declare(strict_types=1);

namespace App\Care;

use App\Patients\Patient;
use App\Refusal;
use Illuminate\Support\Carbon;

/** Children's Act, section 129: from 12 years on a child can say yes alone, when it understands what it is about. The care team judges that. */
final class WhoSaidYes
{
    public const int FROM = 12;

    /** @param  array{by: string, because: string, ...}  $agreed */
    public static function check(Patient $patient, array $agreed, string $today): void
    {
        $young = Carbon::parse($patient->birth_date)->diffInYears(Carbon::parse($today)) < self::FROM;

        match (true) {
            $young && $agreed['by'] === 'patient' => throw new Refusal('A child under 12 cannot say yes alone. Ask the parent or guardian.'),
            ! $young && $agreed['by'] !== 'patient' && mb_strlen($agreed['because']) < 5 => throw new Refusal("{$patient->first_name} can say yes alone. If not, write down why somebody else does."),
            default => null,
        };
    }
}
