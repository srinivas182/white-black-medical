<?php

declare(strict_types=1);

namespace App\Collecting;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What happened to one visit. Nobody can change a line.
 *
 * @property int $id
 * @property string $pickup_id
 * @property string $words
 * @property string $actor
 * @property Carbon $created_at
 */
final class PickupLine extends Model
{
    use BelongsToCentre;

    public const ?string UPDATED_AT = null;

    protected $table = 'lab_pickup_lines';

    protected $fillable = ['pickup_id', 'words', 'actor'];

    protected function casts(): array
    {
        return ['words' => LockedByCentre::class, 'actor' => LockedByCentre::class];
    }
}
