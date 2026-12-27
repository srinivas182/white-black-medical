<?php

declare(strict_types=1);

namespace App\FollowUps;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Care\CareBook;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Look\Looks;
use App\Messages\Messenger;
use App\Patients\Patient;
use App\Refusal;
use App\Updates\Updates;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Nothing for a patient stays only in the head of a doctor: it has a person and a day until somebody has done it. */
final readonly class FollowDesk
{
    public const string UPDATE = 'follow-ups';

    public function __construct(private FollowRules $rules, private Messenger $messenger, private Looks $looks, private Updates $updates, private ActivityLog $log) {}

    public function on(Centre $centre): bool
    {
        return $this->updates->has(self::UPDATE, $centre);
    }

    /** @param  array{source?: string, work_id?: string, letter_id?: string, test_id?: ?string}  $about */
    public function give(Patient $patient, string $title, string $who, string $due, string $key, Centre $centre, StaffMember $me, array $about = []): FollowUp
    {
        $today = Country::of($centre->country)->today();
        ($due < $today->toDateString() || $due > $today->copy()->addDays($this->rules->mostDays)->toDateString()) && throw ValidationException::withMessages(['due' => 'Choose a day from today on, at most two years ahead.']);

        return DB::transaction(function () use ($patient, $title, $who, $due, $key, $centre, $me, $about): FollowUp {
            $first = FollowUp::query()->where('key', $key)->first();

            if ($first !== null) {
                return $first;
            }

            $person = $this->person($who);
            $made = FollowUp::create(['source' => 'hand', ...$about, 'patient_id' => $patient->id, 'title' => $title, 'for_id' => $person->id, 'due_on' => $due, 'made_by' => $me->id, 'key' => $key]);
            $this->line($made, "Written down for {$person->name}, until {$this->day($due)}", $me->name);
            $this->log->centre($me, 'follow.made', ['person' => $patient->name()], patientId: $patient->id);
            $this->tell($person, $due, $centre, $me);

            return $made;
        });
    }

    public function done(string $id, string $note, StaffMember $me): void
    {
        DB::transaction(function () use ($id, $note, $me): void {
            $now = $this->open($id);
            $now->update(['done_at' => now(), 'done_by' => $me->id, 'ended' => 'done']);
            $this->line($now, 'Done'.($note === '' ? '' : ": {$note}"), $me->name);
        });
    }

    public function move(string $id, string $due, string $why, Centre $centre, StaffMember $me): void
    {
        $today = Country::of($centre->country)->today();
        ($due < $today->toDateString() || $due > $today->copy()->addDays($this->rules->mostDays)->toDateString()) && throw ValidationException::withMessages(['due' => 'Choose a day from today on, at most two years ahead.']);
        DB::transaction(function () use ($id, $due, $why, $me): void {
            $now = $this->open($id);
            $this->line($now, "Moved from {$this->day($now->due_on)} to {$this->day($due)}: {$why}", $me->name);
            $now->update(['due_on' => $due]);
        });
    }

    /** @param  bool  $tell  Off when many go over at once: then one message is enough */
    public function hand(string $id, string $who, Centre $centre, StaffMember $me, bool $tell = true): void
    {
        DB::transaction(function () use ($id, $who, $centre, $me, $tell): void {
            $now = $this->open($id);
            $person = $this->person($who);
            $person->id === $now->for_id && throw new Refusal("{$person->name} has it already.");
            $now->update(['for_id' => $person->id]);
            $this->line($now, "Given to {$person->name}", $me->name);
            $tell && $this->tell($person, $now->due_on, $centre, $me);
        });
    }

    /**
     * The test was ordered again, so "test again" is done.
     *
     * @param  list<string>  $tests
     */
    public function ordered(Patient $patient, array $tests, int $number, StaffMember $me): void
    {
        FollowUp::query()->whereIn('patient_id', CareBook::files($patient))->whereNull('done_at')->whereIn('test_id', $tests)->lockForUpdate()->get()->each(function (FollowUp $f) use ($number, $me): void {
            $f->update(['done_at' => now(), 'done_by' => $me->id, 'ended' => 'again']);
            $this->line($f, "Ordered again, number {$number}", $me->name);
        });
    }

    /** The doctor took the words for the patient back or wrote new ones, so the old next step does not count. */
    public function letterGone(string $letter, string $actor): void
    {
        FollowUp::query()->whereNull('done_at')->where('letter_id', $letter)->lockForUpdate()->get()->each(function (FollowUp $f) use ($actor): void {
            $f->update(['done_at' => now(), 'ended' => 'gone']);
            $this->line($f, 'Not needed any more: the doctor has changed what the patient reads', $actor);
        });
    }

    /** Each morning, once for what is due on this day. Late ones stand in red on the page and send nothing. */
    public function morning(Centre $centre): int
    {
        if (! $this->on($centre) || $centre->practice_of !== null) {
            return 0;
        }

        $sent = 0;

        foreach (FollowUp::query()->whereNull('done_at')->where('due_on', Country::of($centre->country)->today()->toDateString())->distinct()->pluck('for_id') as $id) {
            $person = StaffMember::query()->whereKey($id)->where('status', 'active')->first();

            if ($person !== null && $person->phone !== '') {
                $this->messenger->toStaff('follow_today', ['centre' => $this->looks->of($centre)->messageName(), 'link' => route('centre.follow')], $person->phone);
                $sent++;
            }
        }

        return $sent;
    }

    private function open(string $id): FollowUp
    {
        $now = FollowUp::query()->lockForUpdate()->findOrFail($id);

        return $now->done_at === null ? $now : throw new Refusal('This is settled already.');
    }

    private function person(string $who): StaffMember
    {
        $person = StaffMember::query()->where('status', 'active')->find($who);

        return $person !== null && $person->may(Ability::FollowUp) ? $person : throw new Refusal('This colleague does not work here any more, or may not open files. Choose somebody else.');
    }

    private function tell(StaffMember $person, string $due, Centre $centre, StaffMember $me): void
    {
        $person->id === $me->id || $person->phone === '' || $this->messenger->toStaff('task_given', ['centre' => $this->looks->of($centre)->messageName(), 'day' => Carbon::parse($due)->format('j F'), 'link' => route('centre.follow')], $person->phone);
    }

    private function line(FollowUp $f, string $words, string $actor): void
    {
        FollowLine::create(['follow_id' => $f->id, 'words' => $words, 'actor' => $actor]);
    }

    private function day(string $day): string
    {
        return Carbon::parse($day)->format('j M Y');
    }
}
