<?php

declare(strict_types=1);

namespace App\Connections\Services;

use App\Connections\PushService;
use App\Connections\SendFailed;

/** Sends nothing. An address with "gone" is a phone where the app was deleted, "later" one that says so only in the receipt. */
final class TestPush implements PushService
{
    public function send(array $keys, array $notes): array
    {
        $keys['word'] === 'wrong' && throw SendFailed::status(401);

        return array_map(fn (array $n): array => str_contains($n['to'], 'gone') ? ['id' => null, 'gone' => true] : ['id' => (str_contains($n['to'], 'later') ? 'later-' : 'test-').str()->uuid(), 'gone' => false], $notes);
    }

    public function receipts(array $keys, array $ids): array
    {
        $keys['word'] === 'wrong' && throw SendFailed::status(401);

        return array_combine($ids, array_map(fn (string $id): string => str_starts_with($id, 'later-') ? 'gone' : 'ok', $ids));
    }
}
