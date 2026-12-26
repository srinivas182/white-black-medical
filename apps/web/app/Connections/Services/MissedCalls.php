<?php

declare(strict_types=1);

namespace App\Connections\Services;

use App\Connections\PhoneService;
use App\Connections\SendFailed;

/** A small web call signed with a secret (HMAC SHA-256): {"id": "...", "kind": "missed", "from": "+27..."}. */
final readonly class MissedCalls implements PhoneService
{
    private const int SHORTEST = 24;

    /** @param  bool  $test  The test service takes any word */
    public function __construct(private bool $test = false) {}

    public function test(array $keys): void
    {
        $this->test && $this->secret($keys) === 'wrong' && throw new SendFailed('The service does not accept the keys. Check them.');
        ! $this->test && strlen($this->secret($keys)) < self::SHORTEST && throw new SendFailed('The secret is too short. Use at least 24 letters and numbers.');
    }

    public function missed(array $keys, string $content): ?array
    {
        $said = json_decode($content, true);

        return is_array($said) && ($said['kind'] ?? null) === 'missed' && is_string($said['from'] ?? null) && is_scalar($said['id'] ?? null) ? ['id' => substr((string) $said['id'], 0, 100), 'from' => $said['from']] : null;
    }

    public function isSigned(array $keys, string $content, string $signature): bool
    {
        return $this->secret($keys) !== '' && hash_equals('sha256='.hash_hmac('sha256', $content, $this->secret($keys)), $signature);
    }

    /** @param  array<string, string>  $keys */
    private function secret(array $keys): string
    {
        return $keys[$this->test ? 'word' : 'secret'] ?? '';
    }
}
