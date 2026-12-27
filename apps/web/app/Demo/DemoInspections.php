<?php

declare(strict_types=1);

namespace App\Demo;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Inspections\FindingDesk;
use App\Inspections\Inspection;
use App\Inspections\InspectionAsk;
use App\Inspections\InspectionDesk;
use App\Inspections\InspectionFinding;
use App\Machines\CentreMachine;
use App\Notes\Note;
use App\Patients\Patient;
use App\Safety\Incident;
use App\Safety\WorkPaper;
use App\Staff\Learned;
use App\Staff\Training;
use App\Updates\Update;
use App\Updates\Updates;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** A visit of today, one of last year, and one of the spring. Every person, letter and finding is made up. */
final readonly class DemoInspections
{
    public function __construct(private Updates $updates, private InspectionDesk $desk, private FindingDesk $findings) {}

    public function fill(Centre $centre, StaffMember $owner, Country $country): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");
        $row = Update::query()->firstOrNew(['key' => InspectionDesk::UPDATE], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        $this->updates->forget();
        $today = $country->today();
        $day = fn (int $ago): string => $today->copy()->subDays($ago)->toDateString();
        $this->lists($owner, $day);

        $this->past('medicines', 'Pieter Demo', 'DEMO: Check of the medicine cupboard', $day(160), [['medicines', 'must', 'DEMO: The book of one medicine was counted 40 days late.', 30, 20], ['licences', 'must', 'DEMO: One licence hangs in no place where people can read it.', 30, 12]], $owner, $centre);
        $old = $this->past('labour', 'Sara Demo', 'DEMO: Safety at work', $day(75), [['training', 'must', 'DEMO: Two people have no course for first aid.', 30, 41], ['machines', 'now', 'DEMO: The plug of one machine is broken.', 2, 1], ['other', 'must', 'DEMO: Boxes stand in front of the second exit.', 60, null]], $owner, $centre);
        InspectionFinding::query()->where('inspection_id', $old->id)->where('state', 'open')->update(['due_on' => $day(5)]);

        $now = $this->desk->open(['office' => 'health', 'officeName' => '', 'law' => '', 'why' => 'DEMO: Normal inspection of the practice', 'name' => 'Nandi Demo', 'card' => 'DEMO 4471', 'letter' => 'DEMO/2026/118', 'letterOn' => $day(14), 'called' => true, 'subjects' => ['licences', 'machines', 'incidents', 'training'], 'recordsFrom' => $day(365), 'recordsUntil' => $day(0), 'from' => $day(0), 'until' => $day(-3)], $centre, $owner);
        $this->desk->door($now->id, $centre, $owner);
        $this->findings->add($now->id, ['subject' => 'licences', 'weight' => 'must', 'words' => 'DEMO: The fire certificate ends soon, and no new one is asked for.', 'due' => $day(-30), 'key' => (string) str()->uuid(), 'for' => null], $centre, null);
        InspectionAsk::create(['inspection_id' => $now->id, 'key' => (string) str()->uuid(), 'words' => 'DEMO: Please show the note of one visit for high blood pressure.']);
        $patient = Patient::query()->orderBy('file_number')->get()->first(fn (Patient $p): bool => $p->first_name === 'Zanele') ?? Patient::query()->orderBy('file_number')->firstOrFail();
        Note::create(['patient_id' => $patient->id, 'written_by' => $owner->id, 'body' => ['reason' => 'Check of the pressure', 'story' => "{$patient->first_name} feels well and takes the tablets", 'think' => 'High blood pressure, better than before', 'plan' => "Same medicine. Call {$patient->first_name} on 072 555 0100 in three months"], 'closed' => false, 'about_day' => $day(20), 'key' => (string) str()->uuid()]);
        $this->desk->want($now->id, $patient->id, ['parts' => ['notes', 'measured'], 'from' => $day(60), 'until' => $day(0), 'why' => 'DEMO: Is each check of the blood pressure written down?', 'named' => false, 'quiet' => null], $owner);
    }

    /** Only what other parts of the demo have not made. */
    private function lists(StaffMember $owner, callable $day): void
    {
        WorkPaper::query()->where('kind', 'fire')->exists() || array_map(fn (array $p) => WorkPaper::create(['staff_member_id' => $p[0], 'kind' => $p[1], 'title' => null, 'number' => $p[2], 'ends_on' => $day($p[3])]), [[null, 'fire', 'DEMO F 12', -38], [null, 'waste', 'DEMO W 7', -210], [$owner->id, 'hpcsa', 'DEMO MP 01', -95]]);
        CentreMachine::query()->exists() || CentreMachine::create(['name' => 'Demo monitor for blood pressure', 'serial' => 'DEMO-881', 'serial_plain' => 'DEMO881', 'place' => 'Room 1', 'radiation' => false, 'keeps_data' => false, 'helper' => 'Demo service', 'service_months' => 12, 'service_on' => $day(200), 'check_months' => 0, 'stage' => 'use']);

        if (! Learned::query()->exists()) {
            $training = Training::create(['title' => 'Demo: first aid', 'months' => 24]);
            Learned::create(['staff_member_id' => $owner->id, 'training_id' => $training->id, 'day' => $day(120), 'ends_on' => $day(-610), 'proof' => 'DEMO certificate', 'made_by' => $owner->id]);
        }

        Incident::query()->exists() || Incident::create(['number' => 1, 'kind' => 'fall', 'harm' => 'none', 'level' => 4, 'words' => 'DEMO: Slipped at the door. Nothing happened', 'place' => 'Entrance', 'day' => $day(50), 'reported_by' => $owner->id, 'stage' => 'open']);
    }

    /** @param  list<array{string, string, string, int, ?int}>  $found  Subject, weight, words, days to repair, and days it took */
    private function past(string $office, string $name, string $why, string $on, array $found, StaffMember $owner, Centre $centre): Inspection
    {
        $at = Carbon::parse($on, 'UTC')->addHours(8);
        $i = $this->desk->open(['office' => $office, 'officeName' => '', 'law' => '', 'why' => $why, 'name' => $name, 'card' => 'DEMO 1', 'letter' => '', 'letterOn' => '', 'called' => true, 'subjects' => [], 'recordsFrom' => $on, 'recordsUntil' => $on, 'from' => $this->desk->today($centre), 'until' => $this->desk->today($centre)], $centre, $owner);
        // The program lets nobody write down a visit of the past.
        $i->forceFill(['from' => $on, 'until' => $on, 'state' => 'closed', 'closed_at' => $at->copy()->addHours(6), 'report_on' => $on, 'answered_on' => Carbon::parse($on)->addDays(9)->toDateString(), 'checked_at' => $at, 'created_at' => $at])->save();

        foreach ($found as $n => [$subject, $weight, $words, $days, $took]) {
            $done = $took === null ? null : Carbon::parse($on)->addDays($took)->toDateString();
            (new InspectionFinding)->forceFill(['inspection_id' => $i->id, 'key' => (string) str()->uuid(), 'number' => $n + 1, 'subject' => $subject, 'weight' => $weight, 'words' => $words, 'by_inspector' => false, 'due_on' => Carbon::parse($on)->addDays($days)->toDateString(), 'for_id' => $owner->id, 'state' => $done === null ? 'open' : 'closed', 'proof' => $done === null ? null : 'DEMO: Done. The photo hangs in the office.', 'done_by' => $done === null ? null : $owner->id, 'done_on' => $done, 'closed_at' => $done === null ? null : Carbon::parse($done)->addDays(3), 'closed_by_inspector' => $done === null ? null : false, 'created_at' => $at])->save();
        }

        return $i;
    }
}
