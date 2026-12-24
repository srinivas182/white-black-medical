<?php

declare(strict_types=1);

namespace App\Queue;

/** Chosen by a person, never by the computer. The number is the order in the queue. */
enum Urgency: int
{
    case Now = 0;
    case Soon = 1;
    case Normal = 2;

    public static function named(string $name): self
    {
        return match ($name) {
            'now' => self::Now,
            'soon' => self::Soon,
            default => self::Normal,
        };
    }

    public function key(): string
    {
        return strtolower($this->name);
    }

    public function title(): string
    {
        return match ($this) {
            self::Now => 'Help now',
            self::Soon => 'Soon',
            self::Normal => 'In order',
        };
    }
}
