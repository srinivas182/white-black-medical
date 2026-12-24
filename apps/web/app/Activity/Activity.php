<?php

declare(strict_types=1);

namespace App\Activity;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One line in the log of a centre. The database refuses to change or delete it.
 *
 * @property int $id
 * @property string $actor
 * @property string $action
 * @property array<string, string> $details
 * @property Carbon $created_at
 */
final class Activity extends Model
{
    use BelongsToCentre;

    public const null UPDATED_AT = null;

    protected $fillable = ['staff_member_id', 'patient_id', 'actor', 'action', 'details'];

    protected function casts(): array
    {
        return ['actor' => LockedByCentre::class, 'details' => LockedByCentre::class];
    }
}
