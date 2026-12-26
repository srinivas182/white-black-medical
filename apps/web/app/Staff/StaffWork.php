<?php

declare(strict_types=1);

namespace App\Staff;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Start and end of work, and how many days a week. No pay.
 *
 * @property string $id
 * @property string $staff_member_id
 * @property ?string $started_on
 * @property ?string $last_on
 * @property ?string $ended_by
 * @property int $week
 * @property int $yearly
 * @property Carbon $created_at
 */
final class StaffWork extends Model
{
    use BelongsToCentre, HasUuids;

    protected $attributes = ['week' => 5, 'yearly' => 15];

    protected $table = 'staff_works';

    protected $fillable = ['staff_member_id', 'started_on', 'last_on', 'ended_by', 'week', 'yearly'];

    protected function casts(): array
    {
        return ['week' => 'integer', 'yearly' => 'integer'];
    }
}
