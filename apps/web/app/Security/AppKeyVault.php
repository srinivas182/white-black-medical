<?php

declare(strict_types=1);

namespace App\Security;

use Illuminate\Contracts\Encryption\StringEncrypter;

/** Uses the key of the installation. For development and test only: see AppServiceProvider. */
final readonly class AppKeyVault implements KeyVault
{
    public function __construct(private StringEncrypter $encrypter) {}

    public function lock(string $key): string
    {
        return $this->encrypter->encryptString($key);
    }

    public function open(string $lockedKey): string
    {
        return $this->encrypter->decryptString($lockedKey);
    }
}
