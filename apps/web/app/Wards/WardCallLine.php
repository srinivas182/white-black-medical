<?php

declare(strict_types=1);

namespace App\Wards;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One step of a call. Nobody can change it.
 *
 * @property int $id
 * @property string $call_id
 * @property string $kind asked, coming, said, pass, here, off or late
 * @property ?string $words
 * @property ?string $to_id
 * @property ?string $made_by Null: the program
 * @property Carbon $created_at
 */
final class WardCallLine extends Model
{
    use BelongsToCentre;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['call_id', 'kind', 'words', 'to_id', 'made_by'];

    protected $attributes = ['words' => null, 'to_id' => null, 'made_by' => null];

    protected function casts(): array
    {
        return ['words' => LockedByCentre::class];
    }
}
