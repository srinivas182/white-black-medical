<?php

declare(strict_types=1);

namespace App\Diary;

/** What the desk chose on the screen. */
final readonly class BookingWish
{
    public function __construct(public string $service, public string $person, public string $day, public string $time, public ?string $room, public string $reason) {}
}
