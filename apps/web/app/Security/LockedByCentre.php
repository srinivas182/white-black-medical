<?php

declare(strict_types=1);

namespace App\Security;

use App\Tenancy\CentreContext;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Encryption\Encrypter;
use JsonException;

/**
 * Stores a field locked with the key of the current centre.
 *
 * @implements CastsAttributes<mixed, mixed>
 */
final class LockedByCentre implements CastsAttributes
{
    /** @throws JsonException */
    public function get(Model $model, string $key, mixed $value, array $attributes): mixed
    {
        return $value === null ? null : json_decode($this->key()->decryptString((string) $value), true, flags: JSON_THROW_ON_ERROR);
    }

    /** @throws JsonException */
    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value === null ? null : $this->key()->encryptString(json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    private function key(): Encrypter
    {
        return app(CentreKeys::class)->for(app(CentreContext::class)->requireCentreId());
    }
}
