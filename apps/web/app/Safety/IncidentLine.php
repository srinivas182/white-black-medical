<?php

declare(strict_types=1);

namespace App\Safety;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What happened with an incident. Lines are only added.
 *
 * @property int $id
 * @property string $incident_id
 * @property ?string $staff_member_id
 * @property string $text
 * @property Carbon $created_at
 */
final class IncidentLine extends Model
{
    use BelongsToCentre;

    public const null UPDATED_AT = null;

    protected $fillable = ['incident_id', 'staff_member_id', 'text'];

    protected function casts(): array
    {
        return ['text' => LockedByCentre::class];
    }
}
