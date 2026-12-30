<?php

declare(strict_types=1);

namespace App\WardPlan;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Somebody whom colleagues ask first, on one ward and in one shift.
 *
 * @property string $id
 * @property string $ward_id
 * @property string $shift_id
 * @property string $staff_member_id
 * @property ?Carbon $agreed_at
 * @property ?Carbon $off_at
 * @property ?string $off_by
 * @property string $made_by
 * @property Carbon $created_at
 */
final class Champion extends Model
{
    use BelongsToCentre;
    use HasUuids;

    public const ?string UPDATED_AT = null;

    protected $table = 'ward_champions';

    protected $fillable = ['ward_id', 'shift_id', 'staff_member_id', 'agreed_at', 'off_at', 'off_by', 'made_by'];

    protected function casts(): array
    {
        return ['agreed_at' => 'datetime', 'off_at' => 'datetime', 'created_at' => 'datetime'];
    }
}
