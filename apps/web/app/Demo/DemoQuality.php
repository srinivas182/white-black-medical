<?php

declare(strict_types=1);

namespace App\Demo;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Identity\Phone;
use App\Patients\Patient;
use App\Quality\CheckList;
use App\Quality\CheckRound;
use App\Quality\Infection;
use App\Quality\InfectionWatch;
use App\Quality\LessonDesk;
use App\Quality\QualityRules;
use App\Quality\QualityTask;
use App\Quality\RoundDesk;
use App\Quality\TaskDesk;
use App\Safety\Incident;
use App\Safety\IncidentDesk;
use App\Updates\Update;
use App\Updates\Updates;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Half a year of rounds, two reports with the same reason, and an infection that is more than usual. All made up. */
final readonly class DemoQuality
{
    public function __construct(private Updates $updates, private Team $team, private QualityRules $rules, private RoundDesk $rounds, private TaskDesk $tasks, private LessonDesk $lessons, private InfectionWatch $watch, private IncidentDesk $incidents) {}

    /** @param  string  $phone  Of a quality lead. Empty: somebody made up */
    public function fill(Centre $centre, StaffMember $owner, string $phone): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");
        $row = Update::query()->firstOrNew(['key' => TaskDesk::UPDATE], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        $this->updates->forget();
        $lead = $this->team->invite(Phone::from($phone === '' ? '06'.random_int(10_000_000, 99_999_999) : $phone), 'Nomvula Sithebe', ['quality-lead'], $owner);
        $lead->update(['status' => 'active']);
        StaffMember::query()->where('status', 'invited')->update(['status' => 'active']);
        $nurse = StaffMember::query()->get()->first(fn (StaffMember $m): bool => $m->name === 'Thandi Radebe') ?? $owner;
        $hands = $this->rounds->list(null, 'Clean hands', 'hands', [], 30, true);
        $room = $this->rounds->list(null, 'Treatment room', 'ticks', $this->rules->all['start']['room']['lines'], 7, true);

        foreach ([[150, 11], [120, 13], [90, 12], [62, 15], [33, 16]] as [$days, $good]) {
            $this->hands($hands, $good, $days, $lead);
            $this->room($room, 'Room '.(1 + $days % 2), $days > 60 ? [1, 3] : [1], $days - 1, $lead);
        }

        $last = $this->room($room, 'Room 2', [1], 8, $nurse);
        $first = $this->report('Two patients have the same last name. The wrong file was open, and it was noticed in time.', 40, $nurse);
        $second = $this->report('A label was stuck on the tube of another patient. The laboratory called.', 3, $nurse);

        foreach ([$first, $second] as $i) {
            $this->lessons->why($i, ['rush', 'paper'], $lead);
        }

        $this->lessons->tell($first, 'Same last name: ask for the birth date', 'Two files with the same last name were mixed up, and somebody noticed it in time. Now we ask for the birth date before we open a file, each time.', (string) str()->uuid(), $lead);
        $this->tasks->give(['round_id' => $last->id], 'Put hand rub next to the bed in Room 2', $nurse->id, now()->addDays(2)->toDateString(), (string) str()->uuid(), $centre, $lead);
        $this->tasks->give(['incident_id' => $second->id], 'Stick the label on at the bed, never at the desk', $lead->id, now()->subDays(1)->toDateString(), (string) str()->uuid(), $centre, $lead);
        $old = $this->tasks->give(['incident_id' => $first->id], 'A sign at the desk: name and birth date', $nurse->id, now()->subDays(35)->toDateString(), (string) str()->uuid(), $centre, $lead);
        $this->tasks->done($old->id, 'The sign hangs at both desks', true, $centre, $lead);
        QualityTask::query()->whereKey($old->id)->update(['ask_on' => now()->subDay()->toDateString()]);
        $wound = $this->watch->kind(null, ['name' => 'Example: wound infection', 'least' => 2, 'days' => 14, 'report' => 0, 'active' => true]);
        $other = $this->watch->kind(null, ['name' => 'Example: has to be reported', 'least' => 1, 'days' => 14, 'report' => 24, 'active' => true]);
        $people = Patient::query()->orderBy('file_number')->limit(5)->get();
        $add = fn (string $kind, int $who, int $days, string $from, string $place, bool $sure = true, bool $apart = false): Infection => $this->watch->add(['kind_id' => $kind, 'who' => $people->has($who) ? 'patient' : 'visitor', 'patient_id' => $people->get($who)?->id, 'began_on' => now('Africa/Johannesburg')->subDays($days)->toDateString(), 'sure' => $sure, 'from' => $from, 'place' => $place, 'apart' => $apart, 'words' => ''], (string) str()->uuid(), $centre, $nurse);
        $this->watch->end($add($wound->id, 0, 60, 'outside', '')->id, false, now()->subDays(45)->toDateString());
        $add($wound->id, 1, 9, 'here', 'Room 2');
        $add($wound->id, 2, 6, 'here', 'Room 2');
        $add($wound->id, 3, 3, 'unknown', 'Room 1', false);
        $add($other->id, 0, 1, 'outside', '', true, true);
    }

    private function report(string $words, int $days, StaffMember $by): Incident
    {
        return self::then($days, fn (): Incident => $this->incidents->report(['kind' => 'care', 'harm' => 'almost', 'words' => $words, 'place' => 'Desk', 'day' => now()->toDateString()], null, $by, true));
    }

    private function hands(CheckList $list, int $good, int $days, StaffMember $by): void
    {
        $counts = [];

        foreach ($list->lines as $i => $l) {
            $counts[$l['key']] = ['seen' => 4, 'good' => min(4, max(0, $good - $i * 4))];
        }

        self::then($days, fn (): CheckRound => $this->rounds->round($list, 'Ground floor', [], $counts, '', (string) str()->uuid(), $by));
    }

    /** @param  list<int>  $wrong */
    private function room(CheckList $list, string $place, array $wrong, int $days, StaffMember $by): CheckRound
    {
        $ticks = [];

        foreach ($list->lines as $i => $l) {
            $ticks[$l['key']] = in_array($i, $wrong, true) ? 'no' : 'yes';
        }

        return self::then($days, fn (): CheckRound => $this->rounds->round($list, $place, $ticks, [], '', (string) str()->uuid(), $by));
    }

    /**
     * Nobody can change a round, not even we. So it is written as if it was that day.
     *
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    public static function then(int $days, callable $work): mixed
    {
        $before = Carbon::getTestNow();
        Carbon::setTestNow(now()->subDays($days));

        try {
            return $work();
        } finally {
            Carbon::setTestNow($before);
        }
    }
}
