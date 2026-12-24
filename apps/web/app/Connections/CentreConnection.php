<?php

declare(strict_types=1);

namespace App\Connections;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;

/** Locked with the key of the centre: HQ cannot read it. */
final class CentreConnection extends Connection
{
    use BelongsToCentre;

    protected $table = 'connections';

    protected function casts(): array
    {
        return [...parent::casts(), 'keys' => LockedByCentre::class];
    }
}
