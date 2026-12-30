<?php

declare(strict_types=1);

namespace App\HourChart;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Somebody is looked at by the hour, from here to there.
 *
 * @property string $id
 * @property string $stay_id
 * @property string $sheet_id
 * @property string $key
 * @property string $began_by
 * @property Carbon $began_at
 * @property ?string $ended_by
 * @property ?Carbon $ended_at
 */
final class HourChart extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'hour_charts';

    public $timestamps = false;

    protected $fillable = ['stay_id', 'sheet_id', 'key', 'began_by', 'began_at', 'ended_by', 'ended_at'];

    protected $attributes = ['ended_by' => null, 'ended_at' => null];

    protected function casts(): array
    {
        return ['began_at' => 'datetime', 'ended_at' => 'datetime'];
    }
}
