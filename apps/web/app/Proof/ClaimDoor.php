<?php

declare(strict_types=1);

namespace App\Proof;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One named person may look at chosen papers of one claim, for some days.
 *
 * @property string $id
 * @property string $centre_id
 * @property string $claim_id
 * @property array{name: string, company: string} $who
 * @property list<string> $papers
 * @property ?string $appeal_id
 * @property string $code_print
 * @property int $tries
 * @property Carbon $until
 * @property ?Carbon $stopped_at
 * @property ?string $stopped_why
 * @property string $made_by
 * @property Carbon $created_at
 */
final class ClaimDoor extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'claim_doors';

    protected $fillable = ['claim_id', 'who', 'papers', 'appeal_id', 'code_print', 'tries', 'until', 'stopped_at', 'stopped_why', 'made_by'];

    protected function casts(): array
    {
        return ['who' => LockedByCentre::class, 'papers' => 'array', 'until' => 'datetime', 'stopped_at' => 'datetime', 'tries' => 'integer'];
    }
}
