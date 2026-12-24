<?php

declare(strict_types=1);

namespace App\Connections;

use RuntimeException;

/** The words are for people. Answers of a service can hold keys or phone numbers, so they are never copied. */
final class SendFailed extends RuntimeException
{
    /** @param  bool  $later  True: the same way may work in a minute. */
    public function __construct(string $words, public readonly bool $later = false)
    {
        parent::__construct($words);
    }

    public static function status(int $status, string $what = 'the message'): self
    {
        return match (true) {
            $status === 401, $status === 403 => new self('The service does not accept the keys. Check them.'),
            $status === 402 => new self('There is no credit left at the service.'),
            $status === 429, $status >= 500 => new self('The service is too busy or down.', true),
            default => new self("The service refused {$what} (code {$status})."),
        };
    }

    public static function silent(): self
    {
        return new self('The service did not answer.', true);
    }
}
