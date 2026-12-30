<?php

declare(strict_types=1);

namespace App\WardLead;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Who came, who was asked and what this person said, and what was decided. A reason for being away is never asked.
 *
 * @property int $id
 * @property string $ward_id
 * @property string $shift_id
 * @property string $day
 * @property string $kind absent, here, asked, yes, no or note
 * @property ?string $staff_id
 * @property ?string $words
 * @property string $made_by
 * @property Carbon $created_at
 */
final class LeadLine extends Model
{
    use BelongsToCentre;

    protected $table = 'lead_lines';

    public const ?string UPDATED_AT = null;

    protected $fillable = ['ward_id', 'shift_id', 'day', 'kind', 'staff_id', 'words', 'key', 'made_by'];

    protected $attributes = ['staff_id' => null, 'words' => null];

    protected function casts(): array
    {
        return ['words' => LockedByCentre::class, 'day' => 'string', 'created_at' => 'datetime'];
    }
}
