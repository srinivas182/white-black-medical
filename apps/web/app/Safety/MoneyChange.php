<?php

declare(strict_types=1);

namespace App\Safety;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A new account for the money of patients, on its way.
 *
 * @property string $id
 * @property string $kind online or bank
 * @property array{service?: string, keys?: array<string, string>, bank?: ?string} $new
 * @property string $state waiting, agreed, stopped or done
 * @property string $asked_by
 * @property ?string $agreed_by
 * @property ?string $stopped_by
 * @property ?Carbon $starts_at
 * @property Carbon $created_at
 */
final class MoneyChange extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['kind', 'new', 'state', 'asked_by', 'agreed_by', 'stopped_by', 'starts_at'];

    protected $hidden = ['new'];

    protected $attributes = ['agreed_by' => null, 'stopped_by' => null, 'starts_at' => null];

    protected function casts(): array
    {
        return ['new' => LockedByCentre::class, 'starts_at' => 'datetime'];
    }
}
