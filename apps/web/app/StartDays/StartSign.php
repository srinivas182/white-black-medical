<?php

declare(strict_types=1);

namespace App\StartDays;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A lead has looked at a department before it begins.
 *
 * @property int $id
 * @property 'theatre'|'emergency' $department
 * @property string $kind doctor or nurse
 * @property string $print
 * @property string $words
 * @property string $name
 * @property string $made_by
 * @property Carbon $created_at
 */
final class StartSign extends Model
{
    use BelongsToCentre;

    public const ?string UPDATED_AT = null;

    protected $table = 'start_signs';

    protected $fillable = ['department', 'kind', 'print', 'words', 'name', 'made_by'];

    protected function casts(): array
    {
        return ['words' => LockedByCentre::class, 'created_at' => 'datetime'];
    }
}
