<?php

declare(strict_types=1);

namespace App\Diary;

enum VisitState: string
{
    case Booked = 'booked';
    case Arrived = 'arrived';
    case Inside = 'inside';
    case Done = 'done';
    case Missed = 'missed';
    case Cancelled = 'cancelled';

    /**
     * What can come next. A wrong tap can be taken back by one step.
     *
     * @return list<self>
     */
    public function next(): array
    {
        return match ($this) {
            self::Booked => [self::Arrived, self::Missed],
            self::Arrived => [self::Inside, self::Booked, self::Missed],
            self::Inside => [self::Done, self::Arrived],
            self::Done => [self::Inside],
            self::Missed => [self::Booked],
            self::Cancelled => [],
        };
    }

    public function isAhead(): bool
    {
        return $this === self::Booked;
    }
}
