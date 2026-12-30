<?php

declare(strict_types=1);

namespace App\Monitors;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What stood there at one moment: from a monitor, or typed by a person. Never changed.
 *
 * @property int $id
 * @property string $case_id
 * @property ?string $link_id
 * @property ?string $made_by
 * @property ?string $key
 * @property ?Carbon $told_at
 * @property Carbon $at
 * @property array<string, array{0: string, 1: string}> $values Sign => value and unit, as they came
 * @property Carbon $created_at
 */
final class MonitorNumber extends Model
{
    use BelongsToCentre;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['case_id', 'link_id', 'made_by', 'key', 'told_at', 'at', 'values'];

    protected $attributes = ['link_id' => null, 'made_by' => null, 'key' => null, 'told_at' => null];

    protected $dateFormat = 'Y-m-d H:i:s.vP';

    protected function casts(): array
    {
        return ['told_at' => 'datetime', 'at' => 'datetime', 'values' => LockedByCentre::class, 'created_at' => 'datetime'];
    }
}
