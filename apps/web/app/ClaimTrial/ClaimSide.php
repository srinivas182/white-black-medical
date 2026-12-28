<?php

declare(strict_types=1);

namespace App\ClaimTrial;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What the other system says about one claim, and what ours said at that moment. The newest one counts. Nobody can change it.
 *
 * @property int $id
 * @property string $claim_id
 * @property string $kind
 * @property int $cents
 * @property string $our_kind
 * @property int $our_cents
 * @property ?string $reason Null: the same
 * @property ?string $words
 * @property string $made_by
 * @property Carbon $created_at
 */
final class ClaimSide extends Model
{
    use BelongsToCentre;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['claim_id', 'kind', 'cents', 'our_kind', 'our_cents', 'reason', 'words', 'made_by'];

    protected function casts(): array
    {
        return ['cents' => 'integer', 'our_cents' => 'integer', 'words' => LockedByCentre::class];
    }
}
