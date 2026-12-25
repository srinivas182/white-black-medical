<?php

declare(strict_types=1);

namespace App\Sharing;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Somebody opened a shared passport. Never changed.
 *
 * @property int $id
 * @property string $share_id
 * @property string $staff_member_id
 * @property string $name
 * @property Carbon $created_at
 */
final class Look extends Model
{
    public const null UPDATED_AT = null;

    protected $table = 'passport_looks';

    protected $fillable = ['share_id', 'staff_member_id', 'name'];

    protected function casts(): array
    {
        return ['name' => 'encrypted'];
    }
}
