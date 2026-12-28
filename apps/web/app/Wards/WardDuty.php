<?php

declare(strict_types=1);

namespace App\Wards;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $ward_id
 * @property string $shift_id
 * @property string $day
 * @property string $staff_member_id
 * @property Carbon $from_at
 * @property Carbon $until_at
 * @property bool $leads
 * @property ?Carbon $off_at
 */
final class WardDuty extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'ward_duties';

    protected $fillable = ['ward_id', 'shift_id', 'day', 'staff_member_id', 'from_at', 'until_at', 'leads', 'made_by', 'off_by', 'off_at'];

    protected $attributes = ['leads' => false, 'off_by' => null, 'off_at' => null];

    protected function casts(): array
    {
        return ['day' => 'string', 'from_at' => 'datetime', 'until_at' => 'datetime', 'off_at' => 'datetime', 'leads' => 'boolean'];
    }
}
