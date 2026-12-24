<?php

declare(strict_types=1);

namespace App\Connections\Services;

use App\Connections\MessageService;
use App\Connections\SendFailed;
use App\Messages\Letter;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Sends a text that Meta has approved. The name of the text at Meta is the key in messages.json,
 * and its blanks are filled in the same order.
 * https://developers.facebook.com/documentation/business-messaging/whatsapp/messages/send-messages
 */
final class WhatsAppCloud implements MessageService
{
    private const string VERSION = 'v26.0';

    public function send(array $keys, Letter $letter): string
    {
        $text = fn (string $value): array => ['type' => 'text', 'text' => $value];
        $parts = [['type' => 'body', 'parameters' => array_map($text, array_values($letter->values))]];

        if ($letter->template === 'sign_in_code') {
            $parts[] = ['type' => 'button', 'sub_type' => 'url', 'index' => '0', 'parameters' => [$text($letter->values['code'])]];
        }

        try {
            $answer = Http::timeout(8)->withToken($keys['token'])->acceptJson()->withoutRedirecting()
                ->post('https://graph.facebook.com/'.self::VERSION.'/'.rawurlencode($keys['phone_number_id']).'/messages', [
                    'messaging_product' => 'whatsapp', 'recipient_type' => 'individual', 'to' => $letter->phone, 'type' => 'template',
                    'template' => ['name' => $letter->template, 'language' => ['code' => 'en'], 'components' => $parts],
                ]);
        } catch (ConnectionException) {
            throw SendFailed::silent();
        }

        return $answer->successful() ? (string) $answer->json('messages.0.id', '') : throw SendFailed::status($answer->status());
    }
}
