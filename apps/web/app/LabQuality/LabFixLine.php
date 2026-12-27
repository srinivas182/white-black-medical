<?php

declare(strict_types=1);

namespace App\LabQuality;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What happened to it. Nobody can change a line.
 *
 * @property int $id
 * @property string $fix_id
 * @property string $words
 * @property string $actor
 * @property Carbon $created_at
 */
final class LabFixLine extends Model
{
    use BelongsToCentre;

    public const null UPDATED_AT = null;

    protected $fillable = ['fix_id', 'words', 'actor'];

    protected function casts(): array
    {
        return ['words' => LockedByCentre::class];
    }
}
