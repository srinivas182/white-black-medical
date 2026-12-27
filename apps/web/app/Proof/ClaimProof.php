<?php

declare(strict_types=1);

namespace App\Proof;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One paper, as it was released. Never a link into the file.
 *
 * @property string $id
 * @property string $ask_id
 * @property string $kind
 * @property string $state wanted, ready or no
 * @property ?array<string, mixed> $body
 * @property ?string $why
 * @property ?string $done_by
 * @property ?Carbon $done_at
 */
final class ClaimProof extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'claim_papers';

    protected $fillable = ['ask_id', 'kind', 'state', 'body', 'why', 'done_by', 'done_at'];

    protected function casts(): array
    {
        return ['body' => LockedByCentre::class, 'done_at' => 'datetime'];
    }
}
