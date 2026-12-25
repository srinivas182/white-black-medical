<?php

declare(strict_types=1);

namespace App\Buying;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Somebody wants to buy. It stays inside the centre: a vendor hears nothing before the yes.
 *
 * @phpstan-type Delivery array{address: string, person: string, phone: string, note: string}
 *
 * @property string $id
 * @property string $asked_by
 * @property string $why
 * @property Delivery $delivery
 * @property list<array{product: string, name: string, amount: int, price: int}> $lines
 * @property string $state waiting, approved, refused or withdrawn
 * @property ?string $answered_by
 * @property ?string $reason
 * @property ?Carbon $answered_at
 * @property Carbon $created_at
 */
final class BuyRequest extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['asked_by', 'why', 'delivery', 'lines', 'state', 'answered_by', 'reason', 'answered_at'];

    protected $attributes = ['state' => 'waiting', 'answered_by' => null, 'reason' => null, 'answered_at' => null];

    protected function casts(): array
    {
        return ['why' => LockedByCentre::class, 'delivery' => LockedByCentre::class, 'reason' => LockedByCentre::class, 'lines' => 'array', 'answered_at' => 'datetime'];
    }
}
