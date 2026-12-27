<?php

declare(strict_types=1);

namespace App\Repeats;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What happened to one parcel. Nobody can change a line.
 *
 * @property int $id
 * @property string $parcel_id
 * @property string $words
 * @property string $actor
 * @property Carbon $created_at
 */
final class ParcelLine extends Model
{
    use BelongsToCentre;

    public const ?string UPDATED_AT = null;

    protected $table = 'script_parcel_lines';

    protected $fillable = ['parcel_id', 'words', 'actor'];

    protected function casts(): array
    {
        return ['words' => LockedByCentre::class, 'actor' => LockedByCentre::class];
    }
}
