<?php

declare(strict_types=1);

namespace App\Support;

use App\Activity\ActivityLog;
use App\Identity\HqMember;
use App\Messages\Messenger;
use App\Refusal;
use Illuminate\Support\Facades\DB;

/** Questions of centres, vendors and patients, and the answers of HQ. */
final readonly class HelpDesk
{
    /** New questions of one person per day. */
    private const int MOST = 15;

    public function __construct(private Messenger $messenger, private ActivityLog $log) {}

    public function ask(Asker $by, string $topic, string $words, bool $urgent, ?string $page): HelpRequest
    {
        $this->withoutId($words);

        if (HelpRequest::query()->where('account_id', $by->account->id)->where('created_at', '>', now()->subDay())->count() >= self::MOST) {
            throw new Refusal('You sent many questions today. Write more in one of them.');
        }

        return DB::transaction(function () use ($by, $topic, $words, $urgent, $page): HelpRequest {
            $request = HelpRequest::create(['kind' => $by->kind, 'for_centre_id' => $by->centreId, 'vendor_id' => $by->vendorId, 'account_id' => $by->account->id, 'name' => $by->name, 'phone' => $by->account->phone, 'topic' => $topic, 'page' => $page, 'urgent' => $urgent, 'waiting_since' => now()]);
            HelpMessage::create(['request_id' => $request->id, 'from_hq' => false, 'author' => $by->name, 'words' => $words]);

            return $request;
        });
    }

    /** Also opens a finished question again. */
    public function reply(Asker $by, HelpRequest $request, string $words): void
    {
        $this->withoutId($words);
        $request = HelpRequest::query()->lockForUpdate()->findOrFail($request->id);
        HelpMessage::create(['request_id' => $request->id, 'from_hq' => false, 'author' => $by->name, 'words' => $words]);
        // Who writes a second time waits since the first time.
        $request->update(['waiting_since' => $request->stage === 'open' ? $request->waiting_since : now(), 'stage' => 'open', 'unread' => false]);
    }

    public function done(HelpRequest $request): void
    {
        $request->update(['stage' => 'done', 'waiting_since' => null, 'unread' => false]);
    }

    public function read(Asker $by, HelpRequest $request): void
    {
        $request->unread && $request->account_id === $by->account->id && $request->update(['unread' => false]);
    }

    public function answer(HelpRequest $request, string $words, bool $done, HqMember $by): void
    {
        $request = HelpRequest::query()->lockForUpdate()->findOrFail($request->id);
        HelpMessage::create(['request_id' => $request->id, 'from_hq' => true, 'author' => $by->name, 'words' => $words]);
        $request->update(['stage' => $done ? 'done' : 'answered', 'waiting_since' => null, 'unread' => true, 'first_answer_at' => $request->first_answer_at ?? now()]);
        $this->log->hq($by, 'help.answered', ['number' => (string) $request->number]);
        // The words stay inside: a message can be read by anybody who holds the phone.
        $this->messenger->fromHq('help_answer', ['name' => $request->name, 'number' => (string) $request->number, 'link' => route('sign-in')], $request->phone, "help:{$request->id}");
    }

    /** HQ needs no ID number to help, and must not get one of a patient. */
    private function withoutId(string $words): void
    {
        if (preg_match('/(?<!\d)(?:\d[\s-]?){13}(?!\d)/', $words) === 1) {
            throw new Refusal('This looks like an ID number. Take it out. We never need it, and never names of patients.');
        }
    }
}
