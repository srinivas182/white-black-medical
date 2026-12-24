<?php

declare(strict_types=1);

namespace App\Messages;

use App\Tenancy\CentreContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Carries only IDs, so no name or phone number ever stands in the queue. */
final class SendMessage implements ShouldQueue
{
    use Queueable;

    /** A message that may have gone out is not sent twice by the queue itself. Messenger decides about a new try. */
    public int $tries = 1;

    public int $timeout = 60;

    public function __construct(public readonly ?string $centreId, public readonly string $messageId) {}

    public function handle(CentreContext $context, Messenger $messenger): void
    {
        $work = function () use ($messenger): void {
            $message = ($this->centreId === null ? HqMessage::query() : CentreMessage::query())->whereKey($this->messageId)->where('state', 'waiting')->lockForUpdate()->first();
            $message === null || $messenger->deliver($message);
        };

        $this->centreId === null ? HqMessage::query()->getConnection()->transaction($work) : $context->run($this->centreId, $work);
    }
}
