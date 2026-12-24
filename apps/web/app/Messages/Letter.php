<?php

declare(strict_types=1);

namespace App\Messages;

/** One message, ready to be sent. */
final readonly class Letter
{
    /** @param  array<string, string>  $values  In the order of the blanks in the text. */
    public function __construct(public string $template, public array $values, public string $words, public string $phone, public ?string $email = null, public string $sender = 'Black and White Medicals') {}

    public function text(): string
    {
        return $this->words;
    }
}
