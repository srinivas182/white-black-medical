<?php

declare(strict_types=1);

namespace App\Access;

/** What an HQ person may do. HQ never sees inside a centre from here. */
enum HqAbility
{
    case OpenCentres;

    public function allowed(string $role): bool
    {
        return in_array($role, match ($this) {
            self::OpenCentres => ['hq-super-admin', 'hq-onboarding-and-training'],
        }, true);
    }
}
