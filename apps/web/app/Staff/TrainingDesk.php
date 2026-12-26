<?php

declare(strict_types=1);

namespace App\Staff;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Country\Country;
use App\Look\Looks;
use App\Messages\Messenger;
use App\Refusal;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/** Trainings with a day and a proof, and the first and last day of work. */
final readonly class TrainingDesk
{
    public function __construct(private PeopleWorkRules $rules, private ActivityLog $log, private Messenger $messenger, private Looks $looks, private Team $team) {}

    /** A short list to begin with. The centre changes it. */
    public function starter(StaffMember $by): void
    {
        Training::query()->exists() && throw new Refusal('There are trainings on the list already.');
        array_map(fn (array $t): Training => Training::create(['title' => $t['title'], 'months' => $t['months'], 'roles' => []]), $this->rules->trainings);
        $this->log->centre($by, 'staff.training', ['what' => count($this->rules->trainings).' trainings']);
    }

    /** @param  list<string>  $roles */
    public function save(?Training $training, string $title, ?int $months, array $roles, StaffMember $by): void
    {
        Training::query()->where('active', true)->when($training !== null, fn ($q) => $q->whereKeyNot($training?->id))->whereRaw('lower(title) = lower(?)', [$title])->exists() && throw ValidationException::withMessages(['title' => 'This training is on the list already.']);
        $values = ['title' => $title, 'months' => $months, 'roles' => $roles];
        $training === null ? Training::create($values) : $training->update($values);
        $this->log->centre($by, 'staff.training', ['what' => $title]);
    }

    public function off(Training $training, StaffMember $by): void
    {
        $training->update(['active' => false]);
        $this->log->centre($by, 'staff.training_off', ['what' => $training->title]);
    }

    /**
     * One day can count for many people, for example a fire drill.
     *
     * @param  list<string>  $people
     */
    public function learned(Training $training, array $people, string $day, string $proof, Country $country, StaffMember $by): int
    {
        $day > $country->today()->toDateString() && throw ValidationException::withMessages(['day' => 'This day has not come yet.']);
        $n = 0;

        foreach (StaffMember::query()->whereKey($people)->where('status', '<>', 'stopped')->get() as $person) {
            if (Learned::query()->where(['staff_member_id' => $person->id, 'training_id' => $training->id, 'day' => $day, 'gone' => false])->exists()) {
                continue;
            }

            Learned::create(['staff_member_id' => $person->id, 'training_id' => $training->id, 'day' => $day, 'ends_on' => $training->months === null ? null : Carbon::parse($day)->addMonthsNoOverflow($training->months)->toDateString(), 'proof' => $proof, 'made_by' => $by->id]);
            $this->log->centre($by, 'staff.learned', ['person' => $person->name, 'what' => $training->title]);
            $n++;
        }

        return $n;
    }

    public function mistake(Learned $line, StaffMember $by): void
    {
        $line->update(['gone' => true]);
        $this->log->centre($by, 'staff.learned_gone', ['person' => (string) StaffMember::query()->findOrFail($line->staff_member_id)->name, 'what' => $line->training->title]);
    }

    /** @param  array{started: ?string, last: ?string, week: int, yearly: int}  $dates */
    public function dates(StaffMember $of, array $dates, Country $country, StaffMember $by): void
    {
        $of->isOwner() && ! $by->isOwner() && throw new Refusal('Only an owner can change an owner.');
        $work = StaffWork::query()->firstOrNew(['staff_member_id' => $of->id]);
        $new = $dates['last'] !== $work->last_on;
        $dates['started'] !== null && $dates['last'] !== null && $dates['last'] < $dates['started'] && throw ValidationException::withMessages(['last' => 'The last day is before the first day.']);

        if ($new && $dates['last'] !== null) {
            $of->id === $by->id && throw new Refusal('Somebody else has to write down your own last day.');
            $dates['last'] < $country->today()->toDateString() && throw ValidationException::withMessages(['last' => 'This day is over. To stop somebody now, use Team.']);
        }

        $work->fill(['started_on' => $dates['started'], 'last_on' => $dates['last'], 'week' => $dates['week'], 'yearly' => $dates['yearly'], ...($new ? ['ended_by' => $dates['last'] === null ? null : $by->id] : [])])->save();
        $this->log->centre($by, $new && $dates['last'] !== null ? 'staff.leaves' : 'staff.dates', ['person' => $of->name, ...($dates['last'] === null ? [] : ['day' => Carbon::parse($dates['last'])->format('j M Y')])]);
    }

    /** Each morning: whoever had the last day yesterday, has no access any more. Also when the pages are turned off. */
    public function endWork(Country $country): int
    {
        $n = 0;

        foreach (StaffWork::query()->where('last_on', '<', $country->today()->toDateString())->whereNotNull('ended_by')->get() as $work) {
            $of = StaffMember::query()->where('status', '<>', 'stopped')->find($work->staff_member_id);
            $by = StaffMember::query()->find($work->ended_by);

            if ($of === null || $by === null) {
                continue;
            }

            try {
                $this->team->stop($of, $by);
                $n++;
            } catch (Refusal $refusal) {
                // The last owner cannot go. The page shows that the day is over.
                report($refusal);
            }
        }

        return $n;
    }

    public function remind(Centre $centre): int
    {
        $today = Country::of($centre->country)->today();
        $sent = 0;

        foreach (Learned::query()->with('training')->where(['gone' => false, 'reminded' => false])->whereBetween('ends_on', [$today->toDateString(), $today->copy()->addDays($this->rules->remindDays)->toDateString()])->lockForUpdate()->get() as $line) {
            $line->update(['reminded' => true]);
            $of = StaffMember::query()->where('status', 'active')->find($line->staff_member_id);
            $again = Learned::query()->where(['staff_member_id' => $line->staff_member_id, 'training_id' => $line->training_id, 'gone' => false])->where('ends_on', '>', $line->ends_on)->exists();

            if ($of !== null && ! $again && $line->training->active) {
                $this->messenger->toStaff('training_ends', ['centre' => $this->looks->of($centre)->messageName(), 'day' => Carbon::parse((string) $line->ends_on)->format('j F Y'), 'link' => route($of->may(Ability::LookAfterPeople) ? 'centre.work' : 'centre.mine')], $of->phone);
                $sent++;
            }
        }

        return $sent;
    }
}
