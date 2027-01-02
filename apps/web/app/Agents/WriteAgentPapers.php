<?php

declare(strict_types=1);

namespace App\Agents;

use App\Identity\HqMember;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** One paper for each agent who has something to get and a bank account that is old enough. Nobody is paid by this. */
final class WriteAgentPapers implements ShouldQueue
{
    use Queueable;

    /** A second try writes only what is still missing, because a paper takes what is not on an earlier one. */
    public int $tries = 2;

    public int $timeout = 600;

    public function __construct(public readonly string $byId)
    {
        $this->afterCommit();
    }

    public function handle(Agents $agents): void
    {
        $by = HqMember::query()->findOrFail($this->byId);

        foreach (Agent::query()->whereNotNull('bank')->lazyById(200) as $agent) {
            $agents->paper($agent, null, $by);
        }
    }
}
