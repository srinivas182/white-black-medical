<?php

declare(strict_types=1);

namespace App\BillCheck;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Why a line of the two bills is different. It counts as long as both say the same as then.
 *
 * @property int $id
 * @property string $stay_id
 * @property string $print
 * @property string $reason
 * @property ?string $words
 * @property string $made_by
 * @property Carbon $created_at
 */
final class BillSideReason extends Model
{
    use BelongsToCentre;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['stay_id', 'print', 'reason', 'words', 'made_by'];

    protected $attributes = ['words' => null];

    protected function casts(): array
    {
        return ['words' => LockedByCentre::class, 'created_at' => 'datetime'];
    }
}
