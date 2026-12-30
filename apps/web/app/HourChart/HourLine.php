<?php

declare(strict_types=1);

namespace App\HourChart;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What somebody wrote for one hour. Never changed: a correction is a new line that stands in its place.
 *
 * @property string $id
 * @property string $chart_id
 * @property string $key
 * @property Carbon $hour
 * @property array{values: array<string, string>, note: string, why: string} $body
 * @property ?string $corrects_id
 * @property string $staff_id
 * @property Carbon $created_at
 */
final class HourLine extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'hour_lines';

    public const ?string UPDATED_AT = null;

    protected $fillable = ['chart_id', 'key', 'hour', 'body', 'corrects_id', 'staff_id'];

    protected $attributes = ['corrects_id' => null];

    protected function casts(): array
    {
        return ['hour' => 'datetime', 'body' => LockedByCentre::class, 'created_at' => 'datetime'];
    }
}
