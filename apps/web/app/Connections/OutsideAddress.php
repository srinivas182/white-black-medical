<?php

declare(strict_types=1);

namespace App\Connections;

/** A centre types the address of a service itself. It must be a locked line, and never lead into our own network. */
class OutsideAddress
{
    /** @return array{string, array<string, mixed>} The address, and options that hold the line to the number we looked at */
    public function check(string $typed): array
    {
        $url = rtrim(trim($typed), '/');
        $parts = parse_url($url);

        if (! is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/i', $parts['host'] ?? '') !== 1 || array_intersect_key($parts, ['user' => 1, 'pass' => 1, 'query' => 1, 'fragment' => 1]) !== []) {
            throw new SendFailed('The address must begin with https:// and be the name of a server.');
        }

        $numbers = $this->numbers($parts['host']);
        $numbers === [] && throw new SendFailed('This server does not exist. Check the name.');

        foreach ($numbers as $number) {
            if (filter_var($number, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                throw new SendFailed('This server cannot be used.');
            }
        }

        // Without this the name could mean another computer a moment later.
        return [$url, ['curl' => [CURLOPT_RESOLVE => ["{$parts['host']}:".($parts['port'] ?? 443).":{$numbers[0]}"]]]];
    }

    /** @return list<string> */
    protected function numbers(string $host): array
    {
        return gethostbynamel($host) ?: [];
    }
}
