<?php

declare(strict_types=1);

namespace App\Look;

/** How a centre shows itself. Without own choices it is the registered name and the colours of the platform. */
final readonly class Look
{
    public function __construct(public string $registered, public ?string $ownName, public ?string $ownMessageName, public ?string $colour, public ?string $logo) {}

    public function name(): string
    {
        return $this->ownName ?? $this->registered;
    }

    /** Stands in messages: the phone may lie on a table. */
    public function messageName(): string
    {
        return $this->ownMessageName ?? $this->name();
    }

    /** @return array{colour: ?string, logo: ?string} */
    public function front(): array
    {
        return ['colour' => $this->colour, 'logo' => $this->logo];
    }
}
