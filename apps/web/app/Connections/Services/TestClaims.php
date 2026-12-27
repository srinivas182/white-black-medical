<?php

declare(strict_types=1);

namespace App\Connections\Services;

use App\Connections\ClaimService;
use App\Connections\SendFailed;
use Illuminate\Contracts\Cache\Repository;

/**
 * A switch that lives in our own program. Nothing leaves this house, and every answer is invented.
 * The last number of the membership decides: 1 is no member, 2 has nothing left, 3 has R200 left, 4 answers at the second try,
 * 5 refuses the claim, 6 takes the claim and then the line breaks, 9 never answers. Everything else goes well.
 */
final readonly class TestClaims implements ClaimService
{
    public function __construct(private Repository $cache) {}

    public function member(array $keys, string $key, array $about): array
    {
        $this->test($keys);
        $last = substr($about['member'], -1);
        $this->line($last, $key);
        $reference = 'TEST '.strtoupper(substr(hash('sha256', $key), 0, 6));

        return match ($last) {
            '1' => ['active' => 'no', 'left' => 'unknown', 'cents' => null, 'reference' => $reference],
            '2' => ['active' => 'yes', 'left' => 'none', 'cents' => 0, 'reference' => $reference],
            '3' => ['active' => 'yes', 'left' => 'part', 'cents' => 20_000, 'reference' => $reference],
            default => ['active' => 'yes', 'left' => 'enough', 'cents' => 350_000, 'reference' => $reference],
        };
    }

    public function send(array $keys, string $key, array $claim): array
    {
        $this->test($keys);
        $known = $this->status($keys, $key);

        if ($known !== null) {
            return $known;
        }

        $last = substr((string) $claim['aid']['member'], -1);
        $this->line($last, $key);
        $answer = $last === '5' ? ['accepted' => false, 'reference' => '', 'reason' => 'The dependant code does not belong to this member.', 'cents' => null]
            : ['accepted' => true, 'reference' => 'TEST '.strtoupper(substr(hash('sha256', $key), 0, 6)), 'reason' => '', 'cents' => $last === '3' ? 20_000 : (int) $claim['total']];
        $this->cache->put("test-claim:{$key}", $answer, 86_400 * 7);
        $last === '6' && throw SendFailed::silent();

        return $answer;
    }

    public function status(array $keys, string $key): ?array
    {
        $this->test($keys);
        /** @var ?array{accepted: bool, reference: string, reason: string, cents: ?int} $known */
        $known = $this->cache->get("test-claim:{$key}");

        return $known;
    }

    public function test(array $keys): void
    {
        ($keys['word'] ?? '') === 'wrong' && throw new SendFailed('The service does not accept the keys. Check them.');
        ($keys['word'] ?? '') === 'down' && throw SendFailed::silent();
    }

    private function line(string $last, string $key): void
    {
        $last === '9' && throw SendFailed::silent();
        $last === '4' && $this->cache->add("test-line:{$key}", true, 86_400) && throw SendFailed::silent();
    }
}
