<?php

declare(strict_types=1);

namespace App\Connections;

use App\Messages\Letter;

interface MessageService
{
    /**
     * @param  array<string, string>  $keys
     * @return string The number the service gives this message, or an empty text.
     *
     * @throws SendFailed
     */
    public function send(array $keys, Letter $letter): string;
}
