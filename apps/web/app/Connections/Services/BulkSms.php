<?php

declare(strict_types=1);

namespace App\Connections\Services;

use App\Connections\MessageService;
use App\Connections\SendFailed;
use App\Messages\Letter;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/** https://www.bulksms.com/developer/json/v1/ */
final class BulkSms implements MessageService
{
    public function send(array $keys, Letter $letter): string
    {
        try {
            $answer = Http::timeout(8)->withBasicAuth($keys['id'], $keys['secret'])->acceptJson()->withoutRedirecting()
                ->post('https://api.bulksms.com/v1/messages', ['to' => $letter->phone, 'body' => $letter->text(), 'encoding' => 'UNICODE']);
        } catch (ConnectionException) {
            throw SendFailed::silent();
        }

        return $answer->successful() ? (string) $answer->json('0.id', '') : throw SendFailed::status($answer->status());
    }
}
