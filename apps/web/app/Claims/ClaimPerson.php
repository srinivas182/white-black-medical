<?php

declare(strict_types=1);

namespace App\Claims;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * What counts for every claim of one patient.
 *
 * @property string $patient_id
 * @property ?string $member Surname and initials of the main member
 * @property ?bool $agreed The code of the illness may go to the medical aid. Null: not asked
 * @property ?string $agreed_on
 * @property ?string $agreed_way
 * @property ?string $agreed_by
 */
final class ClaimPerson extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['patient_id', 'member', 'agreed', 'agreed_on', 'agreed_way', 'agreed_by'];

    protected $attributes = ['member' => null, 'agreed' => null, 'agreed_on' => null, 'agreed_way' => null, 'agreed_by' => null];

    protected function casts(): array
    {
        return ['member' => LockedByCentre::class, 'agreed' => 'boolean'];
    }
}
