<?php

declare(strict_types=1);

namespace App\Library;

use App\Access\Ability;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Updates\Updates;

/** Who may read and tell lessons. They live on the shelf of the library. */
final readonly class Lessons
{
    public const string UPDATE = 'lessons';

    public function __construct(private Updates $updates) {}

    public function on(Centre $centre): bool
    {
        return $centre->practice_of === null && $this->updates->has(self::UPDATE, $centre) && $this->updates->has(Library::UPDATE, $centre);
    }

    public function isThere(): bool
    {
        return $this->updates->out()->has(self::UPDATE) || $this->updates->rows()->get(self::UPDATE)?->state === 'done';
    }

    /** The page of the library: more people read it when there are lessons. */
    public function opens(Centre $centre, StaffMember $me): bool
    {
        return $me->may(Ability::UseLibrary) || ($me->may(Ability::UseLessons) && $this->on($centre));
    }
}
