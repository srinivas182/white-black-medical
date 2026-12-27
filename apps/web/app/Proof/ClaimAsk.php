<?php

declare(strict_types=1);

namespace App\Proof;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What a medical aid wants to see about one claim.
 *
 * @property string $id
 * @property string $claim_id
 * @property ?string $answer_id
 * @property string $day
 * @property string $until
 * @property string $words
 * @property string $state open, given or gone
 * @property ?string $agreed yes or no
 * @property ?string $agreed_way
 * @property ?Carbon $agreed_at
 * @property ?string $agreed_by
 * @property ?string $given_way
 * @property ?string $given_on
 * @property ?string $given_by
 * @property string $made_by
 * @property Carbon $created_at
 */
final class ClaimAsk extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'claim_asks';

    protected $fillable = ['claim_id', 'answer_id', 'day', 'until', 'words', 'state', 'agreed', 'agreed_way', 'agreed_at', 'agreed_by', 'given_way', 'given_on', 'given_by', 'made_by'];

    protected function casts(): array
    {
        return ['words' => LockedByCentre::class, 'agreed_at' => 'datetime'];
    }
}
