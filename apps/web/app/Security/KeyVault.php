<?php

declare(strict_types=1);

namespace App\Security;

/** Locks and opens the key of a centre. AWS KMS takes this place when hosting is ready. */
interface KeyVault
{
    public function lock(string $key): string;

    public function open(string $lockedKey): string;
}
