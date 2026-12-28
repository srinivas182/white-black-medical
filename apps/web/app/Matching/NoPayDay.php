<?php

declare(strict_types=1);

namespace App\Matching;

use Exception;

/** The file does not say when the medical aid paid. */
final class NoPayDay extends Exception
{
    public function __construct()
    {
        parent::__construct('This file does not say when they paid. Choose the day.');
    }
}
