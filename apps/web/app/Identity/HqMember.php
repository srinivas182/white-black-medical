<?php

declare(strict_types=1);

namespace App\Identity;

use App\Access\HqAbility;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $account_id
 * @property string $name
 * @property string $role
 * @property ?Carbon $ended_at
 */
final class HqMember extends Model
{
    use HasUuids;

    protected $fillable = ['account_id', 'name', 'role', 'ended_at'];

    /** Who left HQ is nowhere found, except when somebody asks for it on purpose. */
    protected static function booted(): void
    {
        self::addGlobalScope('working', fn (Builder $q) => $q->whereNull('ended_at'));
    }

    protected function casts(): array
    {
        return ['ended_at' => 'datetime'];
    }

    public function may(HqAbility $ability): bool
    {
        return $ability->allowed($this->role);
    }
}
