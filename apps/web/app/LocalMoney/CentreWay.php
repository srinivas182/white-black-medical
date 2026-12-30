<?php

declare(strict_types=1);

namespace App\LocalMoney;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The own number of a centre at one way to pay. A new number is a new row, so the old ones stay to be read.
 *
 * @property string $id
 * @property string $way_id
 * @property array{number: string, name: string} $body
 * @property 'waiting'|'agreed'|'stopped' $state
 * @property string $asked_by
 * @property ?string $agreed_by
 * @property ?Carbon $starts_at
 * @property ?Carbon $ended_at
 * @property Carbon $created_at
 */
final class CentreWay extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['way_id', 'body', 'state', 'asked_by', 'agreed_by', 'starts_at', 'ended_at'];

    protected $attributes = ['agreed_by' => null, 'starts_at' => null, 'ended_at' => null];

    protected function casts(): array
    {
        return ['body' => LockedByCentre::class, 'starts_at' => 'datetime', 'ended_at' => 'datetime', 'created_at' => 'datetime'];
    }
}
