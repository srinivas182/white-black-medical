<?php

declare(strict_types=1);

namespace App\LastDays;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What was done after somebody has died, with name and time. Never changed.
 *
 * @property int $id
 * @property string $stay_id
 * @property ?string $sheet_id
 * @property string $key
 * @property 'time'|'done'|'skip'|'undo'|'note'|'hand' $kind
 * @property array<string, mixed> $body
 * @property string $staff_id
 * @property Carbon $created_at
 */
final class LastStep extends Model
{
    use BelongsToCentre;

    protected $table = 'last_steps';

    public const ?string UPDATED_AT = null;

    protected $fillable = ['stay_id', 'sheet_id', 'key', 'kind', 'body', 'staff_id'];

    protected $attributes = ['sheet_id' => null];

    protected function casts(): array
    {
        return ['body' => LockedByCentre::class, 'created_at' => 'datetime'];
    }
}
