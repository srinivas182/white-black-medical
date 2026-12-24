<?php

declare(strict_types=1);

namespace App\Patients;

use RuntimeException;

/** Somebody like this is in the files already. The screen shows who, and asks. */
final class DoublesFound extends RuntimeException
{
    /** @param  list<array{id: string, number: int, name: string, birthDate: string, why: string, sure: bool}>  $doubles */
    public function __construct(public readonly array $doubles)
    {
        parent::__construct('This may be the same person.');
    }
}
