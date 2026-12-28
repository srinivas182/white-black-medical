<?php

declare(strict_types=1);

namespace App\Staff;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Diary\DaysAway;
use App\Diary\Diary;
use App\Diary\Planner;
use App\Look\Looks;
use App\Messages\Messenger;
use App\Messages\PrivateWords;
use App\Refusal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/** Days off: somebody asks, somebody else answers. The computer counts days, a person decides. */
final readonly class LeaveDesk
{
    public const string UPDATE = 'staff';

    public function __construct(private PeopleWorkRules $rules, private Diary $diary, private Planner $planner, private ActivityLog $log, private Messenger $messenger, private Looks $looks, private PrivateWords $private) {}

    /** Asked by the person, or written down by whoever looks after people: then it counts at once. */
    public function write(StaffMember $of, string $kind, string $first, string $last, string $words, string $key, Centre $centre, StaffMember $by): StaffLeave
    {
        $known = StaffLeave::query()->where('key', $key)->first();

        if ($known !== null) {
            return $known;
        }

        $this->check($first, $last, Country::of($centre->country));
        $tells = $this->private->in($words);
        $tells === null || throw ValidationException::withMessages(['words' => "Leave out \"{$tells}\". Nobody has to say what they have."]);
        StaffMember::query()->whereKey($of->id)->lockForUpdate()->firstOrFail();
        StaffLeave::query()->where('staff_member_id', $of->id)->whereIn('state', ['asked', 'yes'])->where('first_day', '<=', $last)->where('last_day', '>=', $first)->exists() && throw new Refusal('There are days off already in this time.');
        $leave = StaffLeave::create(['staff_member_id' => $of->id, 'kind' => $kind, 'first_day' => $first, 'last_day' => $last, 'days' => $this->days($of, $first, $last), 'state' => 'asked', 'words' => $words === '' ? null : $words, 'asked_by' => $by->id, 'key' => $key]);
        $others = $this->leads($of);

        if (($by->id !== $of->id && $by->may(Ability::LookAfterPeople)) || $others->isEmpty()) {
            $this->yes($leave, $of, $centre, $by);

            return $leave;
        }

        $this->log->centre($by, 'staff.leave_asked', ['person' => $of->name]);
        $others->each(fn (StaffMember $m) => $this->messenger->toStaff('leave_asked', ['centre' => $this->looks->of($centre)->messageName(), 'link' => route('centre.work')], $m->phone));

        return $leave;
    }

    public function answer(StaffLeave $leave, bool $yes, ?int $days, string $words, bool $proof, Centre $centre, StaffMember $by): void
    {
        $now = StaffLeave::query()->lockForUpdate()->findOrFail($leave->id);
        $of = StaffMember::query()->findOrFail($now->staff_member_id);
        $now->state === 'asked' || throw new Refusal('Somebody has answered it already.');
        $of->id === $by->id && $this->leads($of)->isNotEmpty() && throw new Refusal('Somebody else has to answer this: it is your own.');
        $now->fill(['answer' => $words === '' ? null : $words, 'proof' => $proof, ...($days === null ? [] : ['days' => $days])]);

        if ($yes) {
            $this->yes($now, $of, $centre, $by);
        } else {
            $words === '' && throw ValidationException::withMessages(['words' => 'Write why not, in a few words.']);
            $now->fill(['state' => 'no', 'answered_by' => $by->id, 'answered_at' => now()])->save();
            $this->log->centre($by, 'staff.leave_no', ['person' => $of->name]);
        }

        $this->messenger->toStaff('leave_answer', ['centre' => $this->looks->of($centre)->messageName(), 'link' => route('centre.mine')], $of->phone);
    }

    /** Not needed any more, or back at work earlier. */
    public function back(StaffLeave $leave, Centre $centre, StaffMember $by): void
    {
        $now = StaffLeave::query()->lockForUpdate()->findOrFail($leave->id);
        $of = StaffMember::query()->findOrFail($now->staff_member_id);
        $today = Country::of($centre->country)->today();
        $mine = $of->id === $by->id;
        in_array($now->state, ['asked', 'yes'], true) && $now->last_day >= $today->toDateString() || throw new Refusal('These days are over.');
        $mine || $by->may(Ability::LookAfterPeople) || abort(404);
        $away = $now->days_away_id === null ? null : DaysAway::query()->find($now->days_away_id);

        if ($now->state === 'yes' && $now->first_day < $today->toDateString()) {
            $last = $today->copy()->subDay()->toDateString();
            $away?->update(['last_day' => $last]);
            $now->update(['last_day' => $last, 'days' => $this->days($of, $now->first_day, $last)]);
        } else {
            $away?->delete();
            $now->update(['state' => 'back', 'days_away_id' => null]);
        }

        $this->log->centre($by, 'staff.leave_back', ['person' => $of->name]);
    }

    /** A paper was shown. We keep that it was seen, not what it says. */
    public function proof(StaffLeave $leave, StaffMember $by): void
    {
        $leave->staff_member_id === $by->id && throw new Refusal('Somebody else has to look at your paper.');
        $leave->update(['proof' => true]);
    }

    /** Working days between two days. A public holiday is no working day. A person can correct the number. */
    public function days(StaffMember $of, string $first, string $last): int
    {
        $week = StaffWork::query()->where('staff_member_id', $of->id)->value('week') ?? 5;
        $n = 0;

        for ($d = Carbon::parse($first); $d->toDateString() <= $last; $d->addDay()) {
            $n += $d->dayOfWeekIso <= max(1, $week) && Country::here()->holiday($d) === null ? 1 : 0;
        }

        return $n;
    }

    private function yes(StaffLeave $leave, StaffMember $of, Centre $centre, StaffMember $by): void
    {
        $line = null;

        // Only people of the diary have a line there. It carries no reason.
        if ($leave->last_day >= Country::of($centre->country)->today()->toDateString() && $this->diary->people()->contains(fn (StaffMember $m): bool => $m->id === $of->id)) {
            $this->planner->away($of->id, $leave->first_day, $leave->last_day, $centre, $by);
            $line = DaysAway::query()->where(['staff_member_id' => $of->id, 'first_day' => $leave->first_day, 'last_day' => $leave->last_day])->value('id');
        }

        $leave->fill(['state' => 'yes', 'answered_by' => $by->id, 'answered_at' => now(), 'days_away_id' => $line])->save();
        $line === null && $this->log->centre($by, 'staff.leave_yes', ['person' => $of->name, 'from' => Carbon::parse($leave->first_day)->format('j M'), 'to' => Carbon::parse($leave->last_day)->format('j M')]);
    }

    /** @return Collection<int, StaffMember> Who else can answer */
    private function leads(StaffMember $not): Collection
    {
        return StaffMember::query()->where('status', 'active')->whereKeyNot($not->id)->get()->toBase()->filter(fn (StaffMember $m): bool => $m->may(Ability::LookAfterPeople))->values();
    }

    private function check(string $first, string $last, Country $country): void
    {
        $today = $country->today();
        $last < $first && throw ValidationException::withMessages(['last' => 'The last day is before the first day.']);
        $first < $today->copy()->subDays(60)->toDateString() && throw ValidationException::withMessages(['first' => 'This is more than 60 days ago.']);
        $last > $today->copy()->addDays((int) $this->rules->leave['aheadDays'])->toDateString() && throw ValidationException::withMessages(['last' => 'This is too far away.']);
        Carbon::parse($first)->diffInDays(Carbon::parse($last)) > (int) $this->rules->leave['longestDays'] && throw ValidationException::withMessages(['last' => 'This is longer than a year.']);
    }
}
