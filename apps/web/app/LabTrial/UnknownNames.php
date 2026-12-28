<?php

declare(strict_types=1);

namespace App\LabTrial;

use Exception;

/** The other system has names and words that we do not know. A person says once what they are. */
final class UnknownNames extends Exception
{
    /** @param  array<string, array{kind: string, said: string, example: string, options: list<string>}>  $ask */
    public function __construct(public readonly array $ask)
    {
        parent::__construct('The other system uses names that we do not know yet. Say what they are. You do this once.');
    }
}
