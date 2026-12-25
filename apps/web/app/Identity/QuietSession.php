<?php

declare(strict_types=1);

namespace App\Identity;

use Illuminate\Session\CacheBasedSessionHandler;
use Illuminate\Session\Store;
use SessionHandlerInterface;

/**
 * For one request that a page sends by itself. The session stays alive, but nothing of this request is kept:
 * it cannot swallow a message that waits for the person, and it does not count as work of the person.
 */
final readonly class QuietSession implements SessionHandlerInterface
{
    private function __construct(private Store $session, private SessionHandlerInterface $inner) {}

    public static function start(Store $session): void
    {
        $session->getHandler() instanceof self || $session->setHandler(new self($session, $session->getHandler()));
    }

    public function write(string $id, string $data): bool
    {
        // Only for this request.
        $this->session->setHandler($this->inner);

        // Only the time is made longer. Writing the old content back could undo what another request saved just now.
        if ($this->inner instanceof CacheBasedSessionHandler) {
            $this->inner->getCache()->touch($id, config()->integer('session.lifetime') * 60);
        }

        return true;
    }

    public function read(string $id): string|false
    {
        return $this->inner->read($id);
    }

    public function open(string $path, string $name): bool
    {
        return $this->inner->open($path, $name);
    }

    public function close(): bool
    {
        return $this->inner->close();
    }

    public function destroy(string $id): bool
    {
        return $this->inner->destroy($id);
    }

    public function gc(int $max_lifetime): int|false
    {
        return $this->inner->gc($max_lifetime);
    }
}
