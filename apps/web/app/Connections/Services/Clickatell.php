<?php

declare(strict_types=1);

namespace App\Connections\Services;

use App\Connections\MessageService;
use App\Connections\SendFailed;
use App\Messages\Letter;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/** One API: https://docs.clickatell.com/channels/one-api/one-api-documentation */
final class Clickatell implements MessageService
{
    public function send(array $keys, Letter $letter): string
    {
        try {
            $answer = Http::timeout(8)->withHeaders(['Authorization' => $keys['api_key']])->acceptJson()->withoutRedirecting()
                ->post('https://platform.clickatell.com/v1/message', ['messages' => [['channel' => 'sms', 'to' => ltrim($letter->phone, '+'), 'content' => $letter->text()]]]);
        } catch (ConnectionException) {
            throw SendFailed::silent();
        }

        if (! $answer->successful()) {
            throw SendFailed::status($answer->status());
        }

        // The call can succeed while the message is refused.
        return $answer->json('messages.0.accepted') === false ? throw new SendFailed('The service refused the message.') : (string) $answer->json('messages.0.apiMessageId', '');
    }
}
