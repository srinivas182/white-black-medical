<?php

declare(strict_types=1);

namespace App\Security;

use App\Centres\Centre;
use Illuminate\Encryption\Encrypter;

/** Each centre has its own key, so its names and notes cannot be read with the key of another centre. */
final class CentreKeys
{
    private const string CIPHER = 'aes-256-gcm';

    /** @var array<string, Encrypter> */
    private array $open = [];

    public function __construct(private readonly KeyVault $vault) {}

    /** A new key, already locked, ready to be stored with the centre. */
    public function newLockedKey(): string
    {
        return $this->vault->lock(Encrypter::generateKey(self::CIPHER));
    }

    public function for(string $centreId): Encrypter
    {
        return $this->open[$centreId] ??= new Encrypter(
            $this->vault->open(Centre::query()->findOrFail($centreId)->locked_key),
            self::CIPHER,
        );
    }
}
