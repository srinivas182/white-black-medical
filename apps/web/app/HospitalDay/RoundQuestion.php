<?php

declare(strict_types=1);

namespace App\HospitalDay;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A question of the patient for the round, and the answer.
 *
 * @property string $id
 * @property string $stay_id
 * @property string $patient_id
 * @property string $key
 * @property string $words
 * @property string $by
 * @property ?string $answer
 * @property ?string $answered_by
 * @property ?Carbon $answered_at
 * @property ?Carbon $off_at
 * @property Carbon $created_at
 */
final class RoundQuestion extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['stay_id', 'patient_id', 'key', 'words', 'by', 'answer', 'answered_by', 'answered_at', 'off_at'];

    protected $attributes = ['answer' => null, 'answered_by' => null, 'answered_at' => null, 'off_at' => null];

    protected function casts(): array
    {
        return ['words' => LockedByCentre::class, 'by' => LockedByCentre::class, 'answer' => LockedByCentre::class, 'answered_at' => 'datetime', 'off_at' => 'datetime'];
    }
}
