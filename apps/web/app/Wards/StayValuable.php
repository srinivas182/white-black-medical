<?php

declare(strict_types=1);

namespace App\Wards;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A thing that the hospital keeps for somebody. Two people saw it. Nobody writes what it is worth.
 *
 * @property string $id
 * @property string $stay_id
 * @property string $what
 * @property string $kept
 * @property string $taken_by
 * @property ?string $witness_id
 * @property string $witness
 * @property Carbon $created_at
 */
final class StayValuable extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['stay_id', 'what', 'kept', 'taken_by', 'witness_id', 'witness'];

    protected function casts(): array
    {
        return ['what' => LockedByCentre::class, 'kept' => LockedByCentre::class, 'witness' => LockedByCentre::class];
    }
}
