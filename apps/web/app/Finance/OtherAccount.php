<?php

declare(strict_types=1);

namespace App\Finance;

use Exception;

/** The file is of an account that this centre never used here. A person has to say that this is right. */
final class OtherAccount extends Exception
{
    public function __construct(public readonly string $end)
    {
        parent::__construct("This file is of another account, ending in {$end}.");
    }
}
