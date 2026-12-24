<?php

declare(strict_types=1);

namespace App\Identity;

use LogicException;

/** Shows the code on the screen, so the test system works before an SMS service is chosen. Never in production. */
final class OnScreenCodeSender implements CodeSender
{
    public function send(Phone $phone, string $code): string
    {
        if (app()->isProduction() || ! config()->boolean('platform.demo')) {
            throw new LogicException('No service for sign-in codes is connected.');
        }

        return $code;
    }
}
