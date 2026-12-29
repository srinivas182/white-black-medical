<?php

declare(strict_types=1);

namespace App\Wards;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A bed that waits for somebody who comes on a planned day.
 *
 * @property string $id
 * @property string $bed_id
 * @property string $plan_id
 * @property bool $at_once Counts from now on. Else from the planned day on
 * @property string $made_by
 * @property ?string $ended_by
 * @property ?Carbon $ended_at
 * @property ?string $end_words
 */
final class BedHold extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['bed_id', 'plan_id', 'at_once', 'made_by', 'ended_by', 'ended_at', 'end_words'];

    protected function casts(): array
    {
        return ['at_once' => 'boolean', 'ended_at' => 'datetime'];
    }
}
