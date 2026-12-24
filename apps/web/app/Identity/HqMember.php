<?php

declare(strict_types=1);

namespace App\Identity;

use App\Access\HqAbility;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $account_id
 * @property string $name
 * @property string $role
 */
final class HqMember extends Model
{
    use HasUuids;

    protected $fillable = ['account_id', 'name', 'role'];

    public function may(HqAbility $ability): bool
    {
        return $ability->allowed($this->role);
    }
}
