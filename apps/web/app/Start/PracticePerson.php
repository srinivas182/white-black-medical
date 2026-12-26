<?php

declare(strict_types=1);

namespace App\Start;

use App\Centres\StaffMember;

/** Read in the real centre, written in practice. Name and phone are locked with another key there. */
final readonly class PracticePerson
{
    /** @param  list<string>  $roles */
    private function __construct(public string $accountId, public string $name, public string $phone, public array $roles) {}

    public static function of(StaffMember $me): self
    {
        return new self($me->account_id, $me->name, $me->phone, $me->roles);
    }
}
