<?php

declare(strict_types=1);

namespace App\Connections\Services;

use App\Connections\MessageService;
use App\Connections\SendFailed;
use App\Messages\Letter;

/** Sends nothing. For test systems and training only: see Catalogue. */
final class TestService implements MessageService
{
    public function send(array $keys, Letter $letter): string
    {
        return $keys['word'] === 'wrong' ? throw new SendFailed('The service does not accept the keys. Check them.') : 'test-'.str()->random(12);
    }
}
