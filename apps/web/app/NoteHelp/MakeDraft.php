<?php

declare(strict_types=1);

namespace App\NoteHelp;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Asks the service. In the background, because it can take half a minute. */
final class MakeDraft implements ShouldQueue
{
    use Queueable;

    /** Not again by itself: the sound is deleted after the first try. The person still has it on the screen. */
    public int $tries = 1;

    public int $timeout = 150;

    public function __construct(public readonly string $centreId, public readonly string $helpId)
    {
        $this->afterCommit();
    }

    public function handle(NoteHelper $helper): void
    {
        $helper->make($this->centreId, $this->helpId);
    }

    public function failed(?Throwable $e): void
    {
        app(NoteHelper::class)->broke($this->centreId, $this->helpId);
    }
}
