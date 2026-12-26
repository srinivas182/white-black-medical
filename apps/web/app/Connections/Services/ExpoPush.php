<?php

declare(strict_types=1);

namespace App\Connections\Services;

use App\Connections\PushService;
use App\Connections\SendFailed;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/** https://docs.expo.dev/push-notifications/sending-notifications/ */
final class ExpoPush implements PushService
{
    private const string ADDRESS = 'https://exp.host/--/api/v2/push/';

    /** A phone that was off for longer gets no old news. */
    private const int KEEP_SECONDS = 86_400;

    public function send(array $keys, array $notes): array
    {
        $answer = $this->ask($keys, 'send', array_map(fn (array $n): array => [
            'to' => $n['to'], 'title' => $n['title'], 'body' => $n['words'], 'data' => ['note' => $n['note']], 'ttl' => self::KEEP_SECONDS,
            // At night without a sound. On Android the channel decides, and the app makes both.
            'channelId' => $n['quiet'] ? 'quiet' : 'news', 'interruptionLevel' => $n['quiet'] ? 'passive' : 'active', 'priority' => $n['urgent'] ? 'high' : 'default', ...($n['quiet'] ? [] : ['sound' => 'default']),
        ], $notes));
        $tickets = $answer->json('data');
        is_array($tickets) && count($tickets) === count($notes) || throw SendFailed::silent();

        return array_values(array_map(fn (array $t): array => ['id' => ($t['status'] ?? '') === 'ok' ? (string) $t['id'] : null, 'gone' => ($t['details']['error'] ?? '') === 'DeviceNotRegistered'], $tickets));
    }

    public function receipts(array $keys, array $ids): array
    {
        $found = $this->ask($keys, 'getReceipts', ['ids' => $ids])->json('data');

        return array_map(fn (array $r): string => match (true) {
            ($r['status'] ?? '') === 'ok' => 'ok', ($r['details']['error'] ?? '') === 'DeviceNotRegistered' => 'gone', default => 'failed',
        }, is_array($found) ? $found : []);
    }

    /**
     * @param  array<string, string>  $keys
     * @param  array<array-key, mixed>  $body
     */
    private function ask(array $keys, string $path, array $body): Response
    {
        try {
            $answer = Http::timeout(8)->withToken($keys['token'])->acceptJson()->withoutRedirecting()->post(self::ADDRESS.$path, $body);
        } catch (ConnectionException) {
            throw SendFailed::silent();
        }

        return $answer->successful() ? $answer : throw SendFailed::status($answer->status());
    }
}
