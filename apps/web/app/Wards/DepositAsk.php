<?php

declare(strict_types=1);

namespace App\Wards;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * How much the hospital asks before a stay. The hospital writes it. The newest line counts.
 *
 * @property int $id
 * @property string $admission_id
 * @property int $cents
 * @property ?string $words
 * @property string $made_by
 * @property Carbon $created_at
 */
final class DepositAsk extends Model
{
    use BelongsToCentre;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['admission_id', 'cents', 'words', 'made_by'];

    protected $table = 'stay_deposit_asks';

    protected function casts(): array
    {
        return ['cents' => 'integer', 'words' => LockedByCentre::class];
    }
}
