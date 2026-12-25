<?php

declare(strict_types=1);

namespace App\Support;

use App\Identity\Account;
use App\Identity\Person;

final readonly class PatientAsker
{
    public static function of(Account $account): Asker
    {
        $people = $account->people()->oldest()->orderBy('id')->get();
        $self = $people->first(fn (Person $p): bool => $p->relation === 'self') ?? $people->first();

        return new Asker('me', $account, $self->first_name ?? 'Patient');
    }
}
