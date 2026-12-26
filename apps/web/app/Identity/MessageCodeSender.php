<?php

declare(strict_types=1);

namespace App\Identity;

use App\Connections\Connections;
use App\Messages\Messenger;
use LogicException;

/** Sends the code by the services of HQ. A test system shows it on the screen, as long as nothing real is connected. */
final readonly class MessageCodeSender implements CodeSender
{
    public function __construct(private Messenger $messenger, private Connections $connections) {}

    public function send(Phone $phone, string $code, ?string $lang = null): ?string
    {
        $sent = $this->messenger->code($phone, $code, $lang);
        $onScreen = config()->boolean('platform.demo') && ! app()->isProduction();

        if ($sent && ! ($onScreen && $this->onlyTest())) {
            return null;
        }

        return $onScreen ? $code : throw new LogicException('No service for sign-in codes is connected.');
    }

    private function onlyTest(): bool
    {
        return array_filter(['sms', 'whatsapp'], fn (string $kind): bool => ! in_array($this->connections->ready($kind)?->service, [null, 'test'], true)) === [];
    }
}
