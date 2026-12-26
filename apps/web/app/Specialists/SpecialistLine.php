<?php

declare(strict_types=1);

namespace App\Specialists;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One line of what happened. Nobody can change it.
 *
 * @property int $id
 * @property string $area teeth, eyes or therapy
 * @property string $words
 * @property string $actor
 * @property Carbon $created_at
 */
final class SpecialistLine extends Model
{
    use BelongsToCentre;

    public const null UPDATED_AT = null;

    protected $fillable = ['patient_id', 'area', 'words', 'actor'];

    protected function casts(): array
    {
        return ['words' => LockedByCentre::class, 'actor' => LockedByCentre::class];
    }
}
