<?php

declare(strict_types=1);

namespace App\Checks;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Somebody was asked to read. Kept, so that nobody is asked each hour.
 *
 * @property int $id
 * @property string $staff_member_id
 * @property string $by_id
 * @property Carbon $created_at
 */
final class PolicyNudge extends Model
{
    use BelongsToCentre;

    public const null UPDATED_AT = null;

    protected $table = 'policy_nudges';

    protected $fillable = ['staff_member_id', 'by_id'];

    protected function casts(): array
    {
        return [];
    }
}
