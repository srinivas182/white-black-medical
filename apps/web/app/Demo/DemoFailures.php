<?php

declare(strict_types=1);

namespace App\Demo;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Failures\FailDesk;
use App\Failures\FailMark;
use App\Failures\FailPlan;
use App\Failures\FailPractice;
use App\Failures\NightCall;
use App\Identity\HqMember;
use App\Quality\QualityTask;
use App\Updates\Update;
use App\Updates\Updates;
use App\Watch\Alarm;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Two plans that count, one that waits, two practices, and calls to the support. Every step and every minute is made up. After DemoWards. */
final readonly class DemoFailures
{
    public function __construct(private Updates $updates, private FailDesk $desk) {}

    public function fill(Centre $centre, StaffMember $owner): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");
        $row = Update::query()->firstOrNew(['key' => FailDesk::UPDATE], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        $this->updates->forget();
        $team = StaffMember::query()->where('status', 'active')->orderBy('id')->get();
        $grace = $team->firstWhere('name', 'Sister Grace Moloi') ?? $team->firstOrFail(fn (StaffMember $m): bool => $m->id !== $owner->id);
        $step = fn (string $key, string $words, string $who, ?int $minutes): array => ['key' => $key, 'words' => $words, 'who' => $who, 'minutes' => $minutes];
        $power = $this->plan('power', 200, [$step('machines', 'Go to each patient whose machine needs power', 'Nurse in charge', 2), $step('light', 'Bring the lamps from the ward office', 'Second nurse', 5), $step('back', 'Look if the generator has started', 'Technical service', 5), $step('list', 'Print the list of the ward, or write names and beds', 'Ward clerk', 10), $step('call', 'Call the support and the technical service', 'Nurse in charge', 15)], $grace, $owner);
        $this->plan('server', 40, [$step('support', 'Call the support', 'Nurse in charge', 5), $step('all', 'Tell all wards to go to paper', 'Bed manager', 10), $step('list', 'Print the list of each ward', 'Ward clerk', 15), $step('back', 'Say when everybody goes back to the program', 'Practice manager', null)], $grace, $owner);
        $this->desk->plan('network', [$step('list', 'Print the list of each ward', 'Ward clerk', 10), $step('calls', 'Call doctors with the numbers of the card', 'Nurse in charge', null)], 60, 'Made-up example: nursing lead and building', (string) str()->uuid(), $grace);

        $this->practice($power, 100, 31, 'Ward A', ['machines' => ['done', 3, null], 'light' => ['missing', 9, 'Made-up example: two of four lamps had no battery'], 'list' => ['done', 16, null], 'call' => ['done', 20, null]], 'Made-up example: nobody knew that the generator is looked at by the technical service', $grace);
        $second = $this->practice($power, 12, 22, 'Ward A and Ward B', ['machines' => ['done', 1, null], 'light' => ['done', 4, null], 'back' => ['missing', 8, 'Made-up example: the key of the generator room was not there'], 'list' => ['done', 9, null], 'call' => ['done', 12, null]], 'Made-up example: faster than the first time', $grace);

        // The older points are repaired, and one of now is on its way.
        if ($this->desk->gives($centre)) {
            $old = FailPractice::query()->orderBy('created_at')->firstOrFail();
            $task = fn (string $practice, string $line, string $title, bool $done): QualityTask => QualityTask::create(['practice_id' => $practice, 'line' => $line, 'title' => $title, 'for_id' => $grace->id, 'due_on' => now()->addDays(5)->toDateString(), 'made_by' => $owner->id, 'key' => (string) str()->uuid(), ...($done ? ['done_at' => now()->subDays(80), 'done_by' => $grace->id, 'note' => 'Made-up example: done', 'look' => 'fine', 'looked_by' => $owner->id, 'looked_at' => now()->subDays(79), 'helped' => true] : [])]);
            $task($old->id, 'light', 'Batteries for four lamps, looked at each month', true);
            $task($old->id, 'back', 'The technical service writes its night number on the plan', true);
        }

        $hq = HqMember::query()->orderBy('created_at')->orderBy('id')->first();

        if ($hq !== null) {
            $this->call($centre, $hq, $second->id, now()->subDays(12)->addMinutes(12), 4, 7, 9, 'Made-up example: practice, the power is gone', 'Practised. All of it worked');
            $this->call($centre, $hq, null, now()->subDays(41)->setTime(0, 40), 6, 9, 52, 'Made-up example: no page opens on Ward B', 'Made-up example: a cable box of the ward had no power');
        }
    }

    /** @param  list<array{key: string, words: string, who: string, minutes: ?int}>  $steps */
    private function plan(string $kind, int $ago, array $steps, StaffMember $by, StaffMember $yes): FailPlan
    {
        $plan = new FailPlan(['kind' => $kind, 'steps' => $steps, 'days' => 60, 'words' => 'Made-up example: nursing lead and building', 'key' => (string) str()->uuid(), 'made_by' => $by->id, 'state' => 'agreed', 'answered_by' => $yes->id, 'answered_at' => now()->subDays($ago - 1)]);
        $plan->created_at = now()->subDays($ago);
        $plan->save();

        return $plan;
    }

    /** @param  array<string, array{string, int, ?string}>  $marks */
    private function practice(FailPlan $plan, int $ago, int $minutes, string $places, array $marks, string $words, StaffMember $by): FailPractice
    {
        $at = now()->subDays($ago)->startOfMinute();
        $p = new FailPractice(['plan_id' => $plan->id, 'places' => $places, 'people' => [$by->id], 'key' => (string) str()->uuid(), 'made_by' => $by->id, 'ended_at' => $at->copy()->addMinutes($minutes), 'ended_by' => $by->id, 'words' => $words]);
        $p->created_at = $at;
        $p->save();

        foreach ($marks as $step => [$state, $after, $said]) {
            $m = new FailMark(['practice_id' => $p->id, 'step' => $step, 'state' => $state, 'words' => $said, 'key' => (string) str()->uuid(), 'made_by' => $by->id]);
            $m->created_at = $at->copy()->addMinutes($after);
            $m->save();
        }

        return $p;
    }

    private function call(Centre $centre, HqMember $hq, ?string $practice, Carbon $at, int $taken, int $back, int $over, string $words, string $lesson): void
    {
        $after = fn (int $n): Carbon => $at->copy()->addMinutes($n);
        $alarm = Alarm::create(['kind' => $practice === null ? 'hospital' : 'practice', 'about' => $centre->id, 'level' => 'now', 'words' => mb_substr($centre->name, 0, 200), 'step' => 1, 'called_at' => $at, 'taken_by' => $hq->id, 'taken_at' => $after($taken), 'ended_at' => $after($over), 'lesson' => $lesson, 'created_at' => $at]);
        $call = new NightCall(['for_centre_id' => $centre->id, 'alarm_id' => $alarm->id, 'practice_id' => $practice, 'name' => 'Sister Grace Moloi', 'phone' => '021 555 0142', 'words' => $words, 'key' => (string) str()->uuid(), 'back_at' => $after($back)]);
        $call->created_at = $at;
        $call->save();
    }
}
