<?php

declare(strict_types=1);

namespace App\Connections\Services;

use App\Connections\SendFailed;
use App\Connections\SignatureService;
use Illuminate\Contracts\Cache\Repository;
use RuntimeException;

/** Signs for real, but with a certificate that we made ourselves: worth nothing outside a test system. PIN 0000 is wrong. */
final readonly class TestSignatures implements SignatureService
{
    public function __construct(private Repository $cache) {}

    public function sign(array $keys, string $account, string $pin, string $document): array
    {
        $this->test($keys);
        $pin === '0000' && throw new SendFailed('The PIN is not right, or your account at the signature service is closed.');
        [$private, $certificate] = $this->cache->remember('test-signature:'.hash('sha256', $account), 86_400, $this->make(...));
        openssl_sign($document, $signature, $private, OPENSSL_ALGO_SHA256) || throw new RuntimeException('No signature.');

        return ['signature' => base64_encode($signature), 'certificate' => $certificate, 'accreditation' => 'PRACTICE'];
    }

    public function test(array $keys): void
    {
        $keys['word'] === 'wrong' && throw new SendFailed('The service does not accept the keys. Check them.');
    }

    /** @return array{string, string} */
    private function make(): array
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]) ?: throw new RuntimeException('No key.');
        $request = openssl_csr_new(['commonName' => 'Practice signature', 'organizationName' => 'Not a real signature'], $key, ['digest_alg' => 'sha256']);
        $paper = $request instanceof \OpenSSLCertificateSigningRequest ? openssl_csr_sign($request, null, $key, 365, ['digest_alg' => 'sha256']) : false;
        $paper === false && throw new RuntimeException('No certificate.');
        openssl_x509_export($paper, $certificate);
        openssl_pkey_export($key, $private);

        return [$private, $certificate];
    }
}
