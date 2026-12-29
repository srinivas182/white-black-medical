<?php

declare(strict_types=1);

namespace App\Wards;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One cleaning of one bed: since when it was needed, who began, and when it was done.
 *
 * @property string $id
 * @property string $bed_id
 * @property Carbon $dirty_at
 * @property ?Carbon $started_at
 * @property ?string $started_by
 * @property ?Carbon $done_at
 * @property ?string $done_by
 * @property ?bool $clean False: it ended with a broken or closed bed
 */
final class BedCleaning extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['bed_id', 'dirty_at', 'started_at', 'started_by', 'done_at', 'done_by', 'clean'];

    protected function casts(): array
    {
        return ['dirty_at' => 'datetime', 'started_at' => 'datetime', 'done_at' => 'datetime', 'clean' => 'boolean'];
    }
}
