<?php

declare(strict_types=1);

namespace App\Finance;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The newest line of a month says if it is closed. Nobody can change a line.
 *
 * @property int $id
 * @property string $month First day
 * @property string $kind closed or opened
 * @property array<string, mixed> $body The sheet of that moment, or the reason
 * @property string $made_by
 * @property Carbon $created_at
 */
final class ClosedMonth extends Model
{
    use BelongsToCentre;

    public const null UPDATED_AT = null;

    protected $fillable = ['month', 'kind', 'body', 'made_by'];

    protected function casts(): array
    {
        return ['month' => 'string', 'body' => LockedByCentre::class];
    }
}
