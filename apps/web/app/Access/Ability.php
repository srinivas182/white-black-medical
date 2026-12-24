<?php

declare(strict_types=1);

namespace App\Access;

/** What a person may do inside a centre. A role that is not listed may not. */
enum Ability
{
    case ManageTeam;
    case SeeActivity;
    case ManagePrices;

    /** @param  list<string>  $roles */
    public function allowed(array $roles): bool
    {
        return array_intersect($roles, match ($this) {
            self::ManageTeam, self::SeeActivity, self::ManagePrices => ['centre-owner', 'practice-manager'],
        }) !== [];
    }
}
