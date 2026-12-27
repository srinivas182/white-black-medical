<?php

declare(strict_types=1);

namespace App\Inspections;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What happened. Nobody can change it.
 *
 * @property int $id
 * @property string $inspection_id
 * @property ?string $finding_id
 * @property string $words
 * @property string $actor
 * @property Carbon $created_at
 */
final class InspectionLine extends Model
{
    use BelongsToCentre;

    public const null UPDATED_AT = null;

    protected $table = 'inspection_lines';

    protected $fillable = ['inspection_id', 'finding_id', 'words', 'actor'];

    protected function casts(): array
    {
        return ['words' => LockedByCentre::class, 'actor' => LockedByCentre::class];
    }
}
