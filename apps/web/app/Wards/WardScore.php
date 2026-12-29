<?php

declare(strict_types=1);

namespace App\Wards;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What the rule of the hospital said about one measurement. Never changed.
 *
 * @property string $id
 * @property string $stay_id
 * @property string $patient_id
 * @property string $vitals_id
 * @property string $rule_id
 * @property array{total: int, top: int, points: array<string, int>, step: int} $result
 * @property Carbon $created_at
 */
final class WardScore extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['stay_id', 'patient_id', 'vitals_id', 'rule_id', 'result'];

    protected function casts(): array
    {
        return ['result' => LockedByCentre::class];
    }
}
