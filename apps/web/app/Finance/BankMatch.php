<?php

declare(strict_types=1);

namespace App\Finance;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What a line of the bank belongs to. A mistake is undone, and the row stays.
 *
 * @property string $id
 * @property string $line_id
 * @property string $kind payment, deposit, cost, statement, fee or other
 * @property ?string $target_id
 * @property int $cents
 * @property ?string $words
 * @property string $made_by
 * @property ?Carbon $undone_at
 * @property Carbon $created_at
 */
final class BankMatch extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['line_id', 'kind', 'target_id', 'cents', 'words', 'made_by', 'undone_at', 'undone_by'];

    protected $attributes = ['target_id' => null, 'words' => null, 'undone_at' => null, 'undone_by' => null];

    protected function casts(): array
    {
        return ['cents' => 'integer', 'words' => LockedByCentre::class, 'undone_at' => 'datetime'];
    }
}
