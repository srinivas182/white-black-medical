<?php

declare(strict_types=1);

namespace App\Counsel;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Somebody opened the extra lock of this file.
 *
 * @property string $id
 * @property string $room_id
 * @property string $staff_member_id
 * @property Carbon $created_at
 */
final class CounselLook extends Model
{
    use BelongsToCentre, HasUuids;

    public const null UPDATED_AT = null;

    protected $fillable = ['room_id', 'staff_member_id'];

    protected function casts(): array
    {
        return [];
    }
}
