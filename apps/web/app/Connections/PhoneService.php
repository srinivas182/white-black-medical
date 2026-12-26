<?php

declare(strict_types=1);

namespace App\Connections;

/** A phone service that tells us about missed calls. It never sends the sound of a call, and we would not take it. */
interface PhoneService
{
    /**
     * Can the signature be trusted? There is nobody to ask: the service calls us.
     *
     * @param  array<string, string>  $keys
     *
     * @throws SendFailed
     */
    public function test(array $keys): void;

    /**
     * @param  array<string, string>  $keys
     * @return ?array{id: string, from: string} Null: signed, but not a missed call. False signature: see isSigned
     */
    public function missed(array $keys, string $content): ?array;

    /** @param  array<string, string>  $keys */
    public function isSigned(array $keys, string $content, string $signature): bool;
}
