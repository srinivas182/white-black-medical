<?php

declare(strict_types=1);

namespace App\Connections\Services;

use App\Connections\PaymentAnswer;
use App\Connections\PaymentService;
use App\Connections\SendFailed;
use Illuminate\Contracts\Cache\Repository;

/** A page of our own that plays the payment service. No money, for test systems and training only: see Catalogue. */
final readonly class TestPayments implements PaymentService
{
    public function __construct(private Repository $cache) {}

    public function start(array $keys, string $reference, int $cents, string $currency, string $back): string
    {
        $this->test($keys);
        $this->cache->put("test-pay:{$reference}", ['state' => 'open', 'cents' => $cents, 'currency' => $currency, 'back' => $back], 86_400);

        return route('demo.pay', $reference);
    }

    /** @return ?array{state: string, cents: int, currency: string, back: string} */
    public function find(string $reference): ?array
    {
        return $this->cache->get("test-pay:{$reference}");
    }

    public function finish(string $reference, bool $paid): string
    {
        $found = $this->find($reference) ?? abort(404);
        $this->cache->put("test-pay:{$reference}", [...$found, 'state' => $paid ? 'paid' : 'failed'], 86_400);

        return $found['back'];
    }

    public function look(array $keys, string $reference): PaymentAnswer
    {
        $found = $this->find($reference);

        return $found === null ? new PaymentAnswer('open') : new PaymentAnswer($found['state'], $found['cents'], $found['currency']);
    }

    public function giveBack(array $keys, string $reference, string $refund, int $cents, string $currency): void
    {
        $this->test($keys);
    }

    public function lookBack(array $keys, string $refund, int $cents): string
    {
        return 'done';
    }

    public function isSigned(array $keys, string $body, array $headers): bool
    {
        return false;
    }

    public function referenceIn(array $call): ?string
    {
        return null;
    }

    public function test(array $keys): void
    {
        $keys['word'] === 'wrong' && throw new SendFailed('The service does not accept the keys. Check them.');
    }

    public function isPractice(array $keys): bool
    {
        return true;
    }
}
