<?php

declare(strict_types=1);

namespace App\ClaimStart;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A warning that a centre has made for itself. It never changes a claim.
 *
 * @property string $id
 * @property ?string $scheme Null: every medical aid
 * @property ?string $service_id
 * @property string $what A key of checks in claim-start.json
 * @property ?int $number Days, or cents
 * @property string $words
 * @property string $state draft, on or off
 * @property string $made_by
 * @property ?string $on_by
 * @property ?Carbon $on_at
 * @property ?string $off_by
 * @property ?Carbon $off_at
 * @property Carbon $created_at
 */
final class OwnCheck extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'own_checks';

    protected $fillable = ['scheme', 'service_id', 'what', 'number', 'words', 'state', 'made_by', 'on_by', 'on_at', 'off_by', 'off_at', 'key'];

    protected $attributes = ['scheme' => null, 'service_id' => null, 'number' => null, 'state' => 'draft', 'on_by' => null, 'on_at' => null, 'off_by' => null, 'off_at' => null];

    protected function casts(): array
    {
        return ['scheme' => LockedByCentre::class, 'words' => LockedByCentre::class, 'number' => 'integer', 'on_at' => 'datetime', 'off_at' => 'datetime'];
    }
}
