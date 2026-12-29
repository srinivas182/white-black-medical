<?php

declare(strict_types=1);

namespace App\Wards;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Another person looked at an opening, and says if it was right.
 *
 * @property int $id
 * @property string $opening_id
 * @property string $opened_by
 * @property bool $right
 * @property ?string $words
 * @property string $made_by
 * @property Carbon $created_at
 */
final class OpeningLook extends Model
{
    use BelongsToCentre;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['opening_id', 'opened_by', 'right', 'words', 'made_by'];

    protected $table = 'ward_opening_looks';

    protected function casts(): array
    {
        return ['right' => 'boolean', 'words' => LockedByCentre::class];
    }
}
