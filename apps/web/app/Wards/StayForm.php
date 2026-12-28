<?php

declare(strict_types=1);

namespace App\Wards;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $plan_id
 * @property ?array{medicines: string, allergies: string, more: string} $health
 * @property ?array{callName: string, callPhone: string, callWho: string, food: string, help: string} $about
 * @property list<string> $packed
 * @property ?Carbon $filled_at
 */
final class StayForm extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['plan_id', 'health', 'about', 'packed', 'filled_at'];

    protected $attributes = ['health' => null, 'about' => null, 'packed' => '[]', 'filled_at' => null];

    protected function casts(): array
    {
        return ['health' => LockedByCentre::class, 'about' => LockedByCentre::class, 'packed' => 'array', 'filled_at' => 'datetime'];
    }
}
