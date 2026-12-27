<?php

declare(strict_types=1);

namespace App\Demo;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Country\Country;
use App\FollowUps\FollowDesk;
use App\FollowUps\FollowLine;
use App\FollowUps\FollowUp;
use App\FollowUps\ResultHands;
use App\Identity\Phone;
use App\Lab\LabTest;
use App\Lab\LabWork;
use App\Patients\Patient;
use App\Updates\Update;
use App\Updates\Updates;
use Illuminate\Support\Facades\DB;

/** Things to do for patients, and a result that cannot wait and stands with one doctor. Goes on top of DemoLetters. Everything is made up. */
final readonly class DemoFollow
{
    public function __construct(private Updates $updates, private Team $team, private FollowDesk $desk, private ResultHands $hands, private DemoBench $bench) {}

    public function fill(Centre $centre, StaffMember $owner, Country $country): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");
        $row = Update::query()->firstOrNew(['key' => FollowDesk::UPDATE], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        $this->updates->forget();
        $second = $this->team->invite(Phone::from('06'.random_int(10_000_000, 99_999_999)), 'Dr Sizwe Ndlovu', ['doctor-and-solo-gp'], $owner);
        $second->update(['status' => 'active']);
        // Only somebody who works here already can get something to do. The owner of the demo has not signed in yet.
        $was = $owner->status;
        $owner->update(['status' => 'active']);
        $people = Patient::query()->get()->keyBy('first_name');
        $today = $country->today();
        $make = fn (string $first, string $title, StaffMember $who, int $days, StaffMember $by): FollowUp => $this->desk->give($people[$first], $title, $who->id, $today->copy()->addDays(max(0, $days))->toDateString(), (string) str()->uuid(), $centre, $by);
        // Nobody can write something down for a day that is over, so the day is changed after it.
        $make('Imraan', 'Call: did he start with the new tablets?', $owner, -2, $owner)->update(['due_on' => $today->copy()->subDays(2)->toDateString()]);
        $make('Karabo', 'Ask about the blood pressure at home', $owner, 0, $owner);
        $make('Lindiwe', 'Look at the letter of the heart doctor', $owner, 0, $second);
        $make('Zanele', 'Test the sugar again', $owner, 20, $owner);
        $make('Karabo', 'Take out the stitches', $second, 5, $owner);

        // What was done in the last weeks.
        foreach ([6, 5, 7, 4, 8, 6, 9] as $week => $many) {
            foreach (range(1, $many) as $i) {
                $day = now()->subWeeks(7 - $week)->startOfWeek()->addDays($i % 5)->addHours(10);
                $old = FollowUp::create(['patient_id' => $people['Karabo']->id, 'title' => 'Call after the visit', 'source' => 'hand', 'for_id' => $owner->id, 'due_on' => $day->copy()->subDays($i % 5 === 0 ? 1 : 0)->toDateString(), 'made_by' => $owner->id, 'key' => (string) str()->uuid(), 'done_at' => $day, 'done_by' => $owner->id, 'ended' => 'done']);
                FollowLine::create(['follow_id' => $old->id, 'words' => 'Done', 'actor' => $owner->name]);
            }
        }

        // Ordered three days ago, and still nothing.
        $late = $this->bench->tube($people['Lindiwe'], LabTest::query()->get()->firstOrFail(fn (LabTest $t): bool => $t->name === 'Sugar'), 60 * 24 * 3, false, $centre, $owner);
        $late->sample->order->forceFill(['created_at' => now()->subDays(3)])->save();
        $late->sample->forceFill(['created_at' => now()->subDays(3)])->save();
        LabWork::query()->where('call', 'open')->get()->each(fn (LabWork $w) => $this->hands->start($w, $centre));
        $owner->update(['status' => $was]);
    }
}
