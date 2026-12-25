<?php

declare(strict_types=1);

namespace App\Safety;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Buying\BuyRequest;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Look\Looks;
use App\Messages\Messenger;
use App\Shelf\Pulls;
use App\Tenancy\CentreContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Messages about one notice for one centre. The notice itself stands on the page of the centre already. */
final class TellCentre implements ShouldQueue
{
    use Queueable;

    /** Not twice: half of the people could hear it two times. Who does not answer stands on the page of the sender. */
    public int $tries = 1;

    /** @param  list<string>  $requests  Whoever ordered it hears it too */
    public function __construct(public readonly string $noticeId, public readonly string $centreId, public readonly array $requests = [])
    {
        $this->afterCommit();
    }

    public function handle(CentreContext $context, Looks $looks, ActivityLog $log, Messenger $messenger): void
    {
        $notice = SafetyNotice::query()->findOrFail($this->noticeId);
        $context->run($this->centreId, function () use ($notice, $looks, $log, $messenger): void {
            $name = $looks->of(Centre::query()->findOrFail($this->centreId))->name();
            app(Pulls::class)->afterNotice($notice, Centre::query()->findOrFail($this->centreId));
            $asked = BuyRequest::query()->whereKey($this->requests)->pluck('asked_by')->all();
            $log->centre(null, 'notice.came', ['number' => (string) $notice->number, 'title' => $notice->title], $notice->sender);

            foreach (StaffMember::query()->where('status', 'active')->get()->filter(fn (StaffMember $m): bool => $m->may(Ability::HandleSafety) || in_array($m->id, $asked, true)) as $person) {
                $messenger->toStaff('safety_notice', ['centre' => $name, 'number' => (string) $notice->number, 'link' => route('centre.notice', $notice->id)], $person->phone);
            }
        });
    }
}
