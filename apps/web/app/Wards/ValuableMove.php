<?php

declare(strict_types=1);

namespace App\Wards;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A thing went back, or lies somewhere else now.
 *
 * @property int $id
 * @property string $valuable_id
 * @property string $kind back or moved
 * @property string $words
 * @property string $made_by
 * @property ?string $witness_id
 * @property ?string $witness
 * @property Carbon $created_at
 */
final class ValuableMove extends Model
{
    use BelongsToCentre;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['valuable_id', 'kind', 'words', 'made_by', 'witness_id', 'witness'];

    protected $table = 'stay_valuable_moves';

    protected function casts(): array
    {
        return ['words' => LockedByCentre::class, 'witness' => LockedByCentre::class];
    }
}
