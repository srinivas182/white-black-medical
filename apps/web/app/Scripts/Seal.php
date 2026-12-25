<?php

declare(strict_types=1);

namespace App\Scripts;

/** Checks an electronic signature ourselves, each time somebody looks. */
final class Seal
{
    /**
     * @param  array{signature: string, certificate: string, accreditation: string, at?: string}  $seal
     * @param  ?int  $when  The moment of signing: the certificate must have been good then
     * @return array{by: string, issuer: string, fits: bool}
     */
    public static function look(string $document, array $seal, ?int $when = null): array
    {
        $paper = @openssl_x509_read($seal['certificate']);
        $facts = $paper === false ? false : openssl_x509_parse($paper);

        if ($paper === false || $facts === false) {
            return ['by' => '', 'issuer' => '', 'fits' => false];
        }

        $name = function (mixed $side): string {
            $value = is_array($side) ? ($side['CN'] ?? $side['O'] ?? '') : '';

            return is_array($value) ? (string) ($value[0] ?? '') : (string) $value;
        };
        $at = $when ?? now()->getTimestamp();

        return [
            'by' => $name($facts['subject'] ?? null), 'issuer' => $name($facts['issuer'] ?? null),
            'fits' => $at >= (int) $facts['validFrom_time_t'] - 300 && $at <= (int) $facts['validTo_time_t'] && openssl_verify($document, (string) base64_decode($seal['signature'], true), $paper, OPENSSL_ALGO_SHA256) === 1,
        ];
    }
}
