<?php

declare(strict_types=1);

namespace App\WardPlan;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A lead has looked at a ward before it begins.
 *
 * @property int $id
 * @property string $ward_id
 * @property string $kind doctor or nurse
 * @property string $print
 * @property string $words
 * @property string $name
 * @property string $made_by
 * @property Carbon $created_at
 */
final class PlanSign extends Model
{
    use BelongsToCentre;

    public const ?string UPDATED_AT = null;

    protected $table = 'ward_plan_signs';

    protected $fillable = ['ward_id', 'kind', 'print', 'words', 'name', 'made_by'];

    protected function casts(): array
    {
        return ['words' => LockedByCentre::class, 'created_at' => 'datetime'];
    }
}
