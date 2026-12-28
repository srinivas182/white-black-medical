<?php

declare(strict_types=1);

namespace App\Inbox;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Somebody reads the results of a colleague who is away.
 *
 * @property string $id
 * @property string $staff_id
 * @property string $cover_id
 * @property string $first_day
 * @property string $last_day
 * @property string $made_by
 * @property ?Carbon $ended_at
 * @property ?string $ended_by
 */
final class ResultStandIn extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['staff_id', 'cover_id', 'first_day', 'last_day', 'made_by', 'ended_at', 'ended_by'];

    protected function casts(): array
    {
        return ['ended_at' => 'datetime'];
    }
}
