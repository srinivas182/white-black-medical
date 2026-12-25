<?php

declare(strict_types=1);

namespace App\Connections\Services;

use App\Connections\CallService;
use App\Connections\SendFailed;
use Illuminate\Contracts\Cache\Repository;

/**
 * A real call straight from browser to browser, without any service. For test systems and training only, see Catalogue:
 * many mobile networks do not let two phones reach each other like this. We only pass on the notes with which both sides find each other.
 */
final readonly class TestCalls implements CallService
{
    private const int KEPT_SECONDS = 600;

    public function __construct(private Repository $cache) {}

    public function ticket(array $keys, string $room, string $side): array
    {
        $this->test($keys);

        return ['kind' => 'test', 'url' => '', 'token' => $room];
    }

    public function close(array $keys, string $room): void
    {
        $this->pass($room, 'server', ['kind' => 'closed']);
    }

    public function out(array $keys, string $room, string $side): void
    {
        $this->pass($room, 'server', ['kind' => 'out', 'text' => $side]);
    }

    public function test(array $keys): void
    {
        $keys['word'] === 'wrong' && throw new SendFailed('The service does not accept the keys. Check them.');
    }

    /** @param  array<string, mixed>  $note */
    public function pass(string $room, string $from, array $note): void
    {
        $this->cache->add("test-call:{$room}", 0, self::KEPT_SECONDS * 6);
        $n = (int) $this->cache->increment("test-call:{$room}");
        $this->cache->put("test-call:{$room}:{$n}", ['n' => $n, 'from' => $from, 'note' => $note], self::KEPT_SECONDS);
    }

    /** @return array{at: int, notes: list<array<string, mixed>>} Notes of the other side after this number. Below zero: only where we are now */
    public function after(string $room, string $side, int $after): array
    {
        $last = (int) $this->cache->get("test-call:{$room}", 0);
        $notes = [];

        for ($n = max($after < 0 ? $last : $after, $last - 60) + 1; $n <= $last; $n++) {
            $found = $this->cache->get("test-call:{$room}:{$n}");

            // The number is given just before the note is there. Then we ask again a moment later.
            if ($found === null) {
                return ['at' => $n - 1, 'notes' => $notes];
            }

            $found['from'] !== $side && $notes[] = $found['note'];
        }

        return ['at' => $last, 'notes' => $notes];
    }
}
