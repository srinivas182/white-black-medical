<?php

declare(strict_types=1);

namespace App\Claims;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * What a centre fills in once.
 *
 * @property ?array{centre: string, people: array<string, array{practice: string, registration: string}>} $numbers
 */
final class ClaimSetup extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['numbers'];

    protected function casts(): array
    {
        return ['numbers' => LockedByCentre::class];
    }
}
