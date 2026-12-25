<?php

declare(strict_types=1);

namespace App\Connections\Services;

use App\Connections\OutsideAddress;
use App\Connections\SendFailed;
use App\Connections\SignatureService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/** The open standard of the Cloud Signature Consortium, version 1: https://cloudsignatureconsortium.org. Not yet tried with a real service. */
final readonly class CloudSignatures implements SignatureService
{
    private const string SHA256 = '2.16.840.1.101.3.4.2.1';

    private const string RSA_SHA256 = '1.2.840.113549.1.1.11';

    public function __construct(private OutsideAddress $outside) {}

    public function sign(array $keys, string $account, string $pin, string $document): array
    {
        $line = $this->open($keys);
        $hash = base64_encode(hash('sha256', $document, true));
        $info = $this->fine($line('credentials/info', ['credentialID' => $account, 'certificates' => 'single', 'certInfo' => false]));
        $der = $info->json('cert.certificates.0');
        $allowed = $this->fine($line('credentials/authorize', ['credentialID' => $account, 'numSignatures' => 1, 'hash' => [$hash], 'PIN' => $pin]), 'The PIN is not right, or your account at the signature service is closed.');
        $signed = $this->fine($line('signatures/signHash', ['credentialID' => $account, 'SAD' => $allowed->json('SAD'), 'hash' => [$hash], 'hashAlgo' => self::SHA256, 'signAlgo' => self::RSA_SHA256]));
        $signature = $signed->json('signatures.0');

        if (! is_string($der) || ! is_string($signature)) {
            throw new SendFailed('The signature service gave no signature.');
        }

        return ['signature' => $signature, 'certificate' => "-----BEGIN CERTIFICATE-----\n".chunk_split($der, 64, "\n")."-----END CERTIFICATE-----\n", 'accreditation' => $keys['accreditation']];
    }

    public function test(array $keys): void
    {
        $this->open($keys);
    }

    /**
     * @param  array<string, string>  $keys
     * @return callable(string, array<string, mixed>): Response
     */
    private function open(array $keys): callable
    {
        [$url, $options] = $this->outside->check($keys['url']);
        $line = fn (): PendingRequest => Http::timeout(12)->withOptions($options)->withoutRedirecting()->acceptJson();
        $ask = function (string $what, array $body, ?string $token = null) use ($line, $url): Response {
            try {
                return ($token === null ? $line() : $line()->withToken($token))->post("{$url}/{$what}", $body);
            } catch (ConnectionException) {
                throw SendFailed::silent();
            }
        };
        $token = $this->fine($ask('oauth2/token', ['grant_type' => 'client_credentials', 'client_id' => $keys['client_id'], 'client_secret' => $keys['client_secret']]), 'The service does not accept the keys. Check them.')->json('access_token');

        return is_string($token) ? fn (string $what, array $body): Response => $ask($what, $body, $token) : throw new SendFailed('This is not a signature service with the CSC standard.');
    }

    private function fine(Response $answer, string $wrong = 'The signature service refused it.'): Response
    {
        return match (true) {
            $answer->successful() => $answer,
            $answer->status() >= 500, $answer->status() === 429 => throw SendFailed::status($answer->status()),
            default => throw new SendFailed($wrong),
        };
    }
}
