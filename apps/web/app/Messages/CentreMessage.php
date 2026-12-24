<?php

declare(strict_types=1);

namespace App\Messages;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;

/** @property ?string $patient_id */
final class CentreMessage extends Message
{
    use BelongsToCentre;

    protected $table = 'messages';

    protected function casts(): array
    {
        return [...parent::casts(), 'phone' => LockedByCentre::class, 'values' => LockedByCentre::class];
    }
}
