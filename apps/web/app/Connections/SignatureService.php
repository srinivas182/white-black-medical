<?php

declare(strict_types=1);

namespace App\Connections;

/** Holds the key of a doctor and signs with it, after the doctor typed the own PIN. We never see the key and never keep the PIN. */
interface SignatureService
{
    /**
     * @param  array<string, string>  $keys
     * @param  string  $account  The number of the doctor's certificate at the service
     * @param  string  $document  What the doctor read. Only its fingerprint leaves this house
     * @return array{signature: string, certificate: string, accreditation: string} Signature in base64, certificate as PEM
     *
     * @throws SendFailed
     */
    public function sign(array $keys, string $account, string $pin, string $document): array;

    /**
     * @param  array<string, string>  $keys
     *
     * @throws SendFailed
     */
    public function test(array $keys): void;
}
