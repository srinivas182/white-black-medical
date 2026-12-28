<?php

declare(strict_types=1);

namespace App\Wards;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $stay_id
 * @property string $patient_id
 * @property string $bed_id
 * @property Carbon $from_at
 * @property ?Carbon $until_at
 * @property string $why
 * @property string $given_by
 * @property ?string $freed_by
 */
final class BedTime extends Model
{
    use BelongsToCentre, HasUuids;

    public $timestamps = false;

    protected $fillable = ['stay_id', 'patient_id', 'bed_id', 'from_at', 'until_at', 'why', 'given_by', 'freed_by'];

    protected $attributes = ['why' => '', 'until_at' => null, 'freed_by' => null];

    protected function casts(): array
    {
        return ['from_at' => 'datetime', 'until_at' => 'datetime'];
    }
}
