<?php

declare(strict_types=1);

namespace App\Safety;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Look\Looks;
use App\Messages\Messenger;
use App\Staff\LeaveDesk;
use App\Updates\Updates;
use Illuminate\Support\Carbon;

/** Registrations and licences that end. We remind and show it in red. Nobody is locked out by a computer. */
final readonly class PaperDesk
{
    public function __construct(private SafetyRules $rules, private ActivityLog $log, private Messenger $messenger, private Looks $looks, private Updates $updates) {}

    public function add(?StaffMember $of, string $kind, ?string $title, string $number, string $endsOn, StaffMember $by): WorkPaper
    {
        // The new one takes the place of the old one.
        WorkPaper::query()->where(['staff_member_id' => $of?->id, 'kind' => $kind, 'title' => $title, 'gone' => false])->update(['gone' => true]);
        $paper = WorkPaper::create(['staff_member_id' => $of?->id, 'kind' => $kind, 'title' => $title, 'number' => $number, 'ends_on' => $endsOn]);
        $this->log->centre($by, 'paper.added', ['what' => $this->title($paper), 'person' => $of === null ? '' : $of->name]);

        return $paper;
    }

    public function remove(WorkPaper $paper, StaffMember $by): void
    {
        $paper->update(['gone' => true]);
        $this->log->centre($by, 'paper.removed', ['what' => $this->title($paper), 'person' => $paper->staff_member_id === null ? '' : StaffMember::query()->findOrFail($paper->staff_member_id)->name]);
    }

    public function title(WorkPaper $paper): string
    {
        return $paper->title ?? $this->rules->paperTitle($paper->staff_member_id === null ? 'centre' : 'person', $paper->kind);
    }

    /** Days until the last day. Below zero: it has ended. */
    public static function left(WorkPaper $paper, Country $country): int
    {
        return (int) Carbon::parse($country->today()->toDateString())->diffInDays(Carbon::parse($paper->ends_on), false);
    }

    /** Called each morning, inside the centre. The person and the leads get it, each step once. */
    public function remind(Centre $centre): int
    {
        $country = Country::of($centre->country);
        $sent = 0;

        foreach (WorkPaper::query()->where('gone', false)->where('ends_on', '<=', $country->today()->addDays(max($this->rules->remind()))->toDateString())->lockForUpdate()->get() as $paper) {
            $left = self::left($paper, $country);
            $steps = array_filter($this->rules->remind(), fn (int $d): bool => $left <= $d);

            if ($left < 0 || $steps === [] || ($paper->reminded !== null && $paper->reminded <= min($steps))) {
                continue;
            }

            foreach (StaffMember::query()->where('status', 'active')->get()->filter(fn (StaffMember $m): bool => $m->id === $paper->staff_member_id || $m->may(Ability::HandleSafety) || ($paper->staff_member_id !== null && $m->may(Ability::LookAfterPeople) && $this->updates->has(LeaveDesk::UPDATE, $centre))) as $person) {
                $this->messenger->toStaff('paper_ends', ['centre' => $this->looks->of($centre)->name(), 'day' => Carbon::parse($paper->ends_on)->format('j F Y'), 'link' => route($person->may(Ability::HandleSafety) || $paper->staff_member_id === null || ! $this->updates->has(LeaveDesk::UPDATE, $centre) ? 'centre.safety' : 'centre.'.($person->may(Ability::LookAfterPeople) ? 'work' : 'mine'))], $person->phone);
                $sent++;
            }

            $paper->update(['reminded' => min($steps)]);
        }

        return $sent;
    }
}
