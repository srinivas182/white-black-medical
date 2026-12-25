<?php

declare(strict_types=1);

namespace App\Connections\Services;

use App\Connections\CallService;
use App\Connections\SendFailed;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/** https://docs.livekit.io/frontends/reference/tokens-grants/ and the RoomService API. Runs as a service, or on an own server. */
final class LiveKit implements CallService
{
    /** Only for coming in. Who is inside stays inside. */
    private const int TICKET_SECONDS = 300;

    /** Shorter: who was sent out must not come back with an old ticket. */
    private const int INTERPRETER_SECONDS = 30;

    public function ticket(array $keys, string $room, string $side): array
    {
        $this->address($keys);

        // The side is the name. A second page of the same side takes the place of the first.
        return ['kind' => 'livekit', 'url' => $keys['url'], 'token' => $this->token($keys, ['roomJoin' => true, 'room' => $room, 'canPublish' => true, 'canSubscribe' => true, 'canPublishData' => false, 'canPublishSources' => $side === 'interpreter' ? ['microphone'] : ['camera', 'microphone']], $side, $side === 'interpreter' ? self::INTERPRETER_SECONDS : self::TICKET_SECONDS)];
    }

    public function close(array $keys, string $room): void
    {
        $this->ask($keys, 'DeleteRoom', ['room' => $room], ['roomCreate' => true], [404]);
    }

    public function out(array $keys, string $room, string $side): void
    {
        $this->ask($keys, 'RemoveParticipant', ['room' => $room, 'identity' => $side], ['roomAdmin' => true, 'room' => $room], [404]);
    }

    public function test(array $keys): void
    {
        $this->ask($keys, 'ListRooms', ['names' => ['none']], ['roomList' => true]);
    }

    /**
     * @param  array<string, string>  $keys
     * @param  array<string, mixed>  $body
     * @param  array<string, mixed>  $may
     * @param  list<int>  $fine
     */
    private function ask(array $keys, string $what, array $body, array $may, array $fine = []): void
    {
        try {
            $answer = Http::timeout(8)->withToken($this->token($keys, $may, 'server'))->acceptJson()->withoutRedirecting()->post($this->address($keys)."/twirp/livekit.RoomService/{$what}", $body);
        } catch (ConnectionException) {
            throw SendFailed::silent();
        }

        if (! $answer->successful() && ! in_array($answer->status(), $fine, true)) {
            throw in_array($answer->status(), [401, 403], true) ? new SendFailed('The service does not accept the keys. Check them.') : SendFailed::status($answer->status());
        }
    }

    /**
     * Only a locked line. Without it only on this computer, for tests.
     *
     * @param  array<string, string>  $keys
     */
    private function address(array $keys): string
    {
        $url = rtrim($keys['url'], '/');

        if (preg_match('#^wss://[a-z0-9.-]+(:\d+)?$#i', $url) !== 1 && (app()->isProduction() || preg_match('#^ws://(localhost|127\.0\.0\.1)(:\d+)?$#', $url) !== 1)) {
            throw new SendFailed('The address must begin with wss:// and have nothing after the name.');
        }

        return (string) preg_replace('#^ws#i', 'http', $url);
    }

    /**
     * @param  array<string, string>  $keys
     * @param  array<string, mixed>  $may
     */
    private function token(array $keys, array $may, string $who, int $seconds = self::TICKET_SECONDS): string
    {
        $part = fn (array $data): string => rtrim(strtr(base64_encode(json_encode($data, JSON_THROW_ON_ERROR)), '+/', '-_'), '=');
        $words = $part(['alg' => 'HS256', 'typ' => 'JWT']).'.'.$part(['iss' => $keys['api_key'], 'sub' => $who, 'nbf' => now()->getTimestamp() - 10, 'exp' => now()->getTimestamp() + $seconds, 'video' => $may]);

        return $words.'.'.rtrim(strtr(base64_encode(hash_hmac('sha256', $words, $keys['api_secret'], true)), '+/', '-_'), '=');
    }
}
