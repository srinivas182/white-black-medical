<?php

declare(strict_types=1);

namespace App\Push;

use App\Messages\CentreMessage;
use App\Messages\HqMessage;
use App\Messages\Message;
use App\Messages\Messenger;
use App\Tenancy\CentreContext;
use Illuminate\Support\Facades\DB;

/** Asks the push service what became of the notifications. What reached no phone goes out the other way. */
final readonly class PushReceipts
{
    /** Without news after this time a message counts as not arrived, and goes out the other way. Better twice than never. */
    private const int HOURS = 2;

    public function __construct(private PushDesk $desk, private PushRules $rules, private Messenger $messenger, private CentreContext $context) {}

    /** @return int How many had news */
    public function look(): int
    {
        $connection = $this->desk->connection();
        $news = 0;

        if ($connection !== null) {
            $waiting = DB::table('push_tickets')->where('state', 'sent')->whereBetween('created_at', [now()->subHours(self::HOURS), now()->subMinutes($this->rules->receiptMinutes)])->oldest('created_at')->limit(5000)->pluck('id');

            foreach ($waiting->chunk(1000) as $ids) {
                foreach ($this->desk->service($connection)->receipts($connection->keys, array_values($ids->map(strval(...))->all())) as $id => $state) {
                    $state === 'gone' && PushPhone::query()->whereIn('id', DB::table('push_tickets')->where('id', $id)->select('push_phone_id'))->delete();
                    DB::table('push_tickets')->where('id', $id)->update(['state' => $state === 'ok' ? 'ok' : 'failed']);
                    $news++;
                }
            }
        }

        // A message is finished when no phone of it is without news. Too long without news counts as not arrived.
        foreach (DB::table('push_tickets')->groupBy('message_id', 'for_centre_id')->select('message_id', 'for_centre_id')->selectRaw("bool_or(state = 'ok') as arrived")
            ->havingRaw("not bool_or(state = 'sent') or max(created_at) < ?", [now()->subHours(self::HOURS)])->get() as $row) {
            $this->tell($row->for_centre_id === null ? null : (string) $row->for_centre_id, (string) $row->message_id, (bool) $row->arrived);
        }

        DB::table('push_notes')->where('created_at', '<', now()->subDays($this->rules->keepDays))->delete();

        return $news;
    }

    private function tell(?string $centreId, string $messageId, bool $arrived): void
    {
        $work = function () use ($centreId, $messageId, $arrived): void {
            $message = ($centreId === null ? HqMessage::query() : CentreMessage::query())->whereKey($messageId)->lockForUpdate()->first();
            $message instanceof Message && $message->way === 'push' && $this->messenger->report($message, $arrived);
            DB::table('push_tickets')->where('message_id', $messageId)->delete();
        };
        $centreId === null ? DB::transaction($work) : $this->context->run($centreId, $work);
    }
}
