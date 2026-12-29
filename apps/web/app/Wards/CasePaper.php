<?php

declare(strict_types=1);

namespace App\Wards;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A short summary for a medical aid, as a person ticked it. The program sends it to nobody.
 *
 * @property string $id
 * @property string $stay_id
 * @property list<array{label: string, text: string}> $lines
 * @property string $made_by
 * @property string $key
 * @property Carbon $created_at
 */
final class CasePaper extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['stay_id', 'lines', 'made_by', 'key'];

    protected function casts(): array
    {
        return ['lines' => LockedByCentre::class];
    }
}
