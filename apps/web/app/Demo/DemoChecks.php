<?php

declare(strict_types=1);

namespace App\Demo;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Checks\Marks;
use App\Checks\RiskDesk;
use App\LabQuality\LabMethodVersion;
use App\LabQuality\MethodDesk;
use App\Quality\CheckRound;
use App\Quality\QualityTask;
use App\Quality\RoundDesk;
use App\Quality\TaskDesk;
use App\Updates\Update;
use App\Updates\Updates;
use RuntimeException;

/** On top of the demo for quality: walks with drawn pictures, repairs, policies and risks. All made up, also the policies. */
final readonly class DemoChecks
{
    public function __construct(private Updates $updates, private RoundDesk $rounds, private TaskDesk $tasks, private MethodDesk $policies, private RiskDesk $risks) {}

    public function fill(Centre $centre, StaffMember $owner): void
    {
        $row = Update::query()->firstOrNew(['key' => Marks::UPDATE], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        $this->updates->forget();
        $people = StaffMember::query()->where('status', 'active')->orderBy('id')->get();
        $lead = $people->first(fn (StaffMember $m): bool => in_array('quality-lead', $m->roles, true)) ?? $owner;
        $nurse = $people->first(fn (StaffMember $m): bool => in_array('nurse', $m->roles, true)) ?? $owner;
        $this->walks($centre, $lead, $nurse, $owner);
        $this->rules($centre, $lead, $owner, $people->all());
        $this->risks($centre, $lead, $nurse, $owner);
    }

    private function walks(Centre $centre, StaffMember $lead, StaffMember $nurse, StaffMember $owner): void
    {
        $list = $this->rounds->list(null, 'Way out and store room', 'ticks', ['The way out is free', 'The fire extinguisher hangs in its place', 'Every light works', 'Boxes stand off the floor', 'The door of the store room is locked', 'The first aid box is full'], 14, true);
        $key = array_column($list->lines, 'key');
        $walk = fn (int $days, StaffMember $by, array $no, array $points = []): CheckRound => DemoQuality::then($days, fn (): CheckRound => $this->rounds->round($list, 'Ground floor', array_combine($key, array_map(fn (int $i): string => in_array($i, $no, true) ? 'no' : 'yes', array_keys($key))), [], '', (string) str()->uuid(), $by, $points));
        $walk(75, $lead, [0, 3]);
        $walk(61, $nurse, [3]);
        $walk(40, $lead, [3]);
        $first = $walk(27, $nurse, [3], [$key[3] => ['words' => 'Boxes stand on the floor next to the pipe', 'file' => self::picture(false)]]);
        $task = DemoQuality::then(26, fn (): QualityTask => $this->tasks->give(['round_id' => $first->id, 'line' => $key[3], 'want_photo' => true], 'Ground floor: put up a shelf for the boxes', $nurse->id, now()->addDays(10)->toDateString(), (string) str()->uuid(), $centre, $lead));
        DemoQuality::then(18, fn () => $this->tasks->done($task->id, 'A shelf hangs, all boxes are on it', false, $centre, $nurse, self::picture(true)));
        DemoQuality::then(17, fn () => $this->tasks->judge($task->id, true, '', $lead));
        $last = $walk(3, $nurse, [0, 2], [$key[0] => ['words' => 'Two chairs stand in the way', 'file' => self::picture(false)], $key[2] => ['words' => 'One lamp at the back is dark', 'file' => null]]);
        $free = DemoQuality::then(2, fn (): QualityTask => $this->tasks->give(['round_id' => $last->id, 'line' => $key[0], 'want_photo' => true], 'Ground floor: keep the way out free', $nurse->id, now()->addDays(3)->toDateString(), (string) str()->uuid(), $centre, $lead));
        DemoQuality::then(1, fn () => $this->tasks->done($free->id, 'The chairs stand in the waiting room now', false, $centre, $nurse, self::picture(true)));
    }

    /** @param  array<array-key, StaffMember>  $people */
    private function rules(Centre $centre, StaffMember $lead, StaffMember $owner, array $people): void
    {
        $to = [$centre, $lead, $owner, $people];
        $this->rule($to, 'Example: clean hands', [], "Clean your hands before and after each patient.\nThere is hand rub at every bed. Tell the desk when it is empty.\nNo rings and no watch while you work with patients.", 120, 400, 3);
        $this->rule($to, 'Example: phones and photos', [], "No photo of a patient with your own phone.\nA photo of a room or a thing is fine, when nobody is on it.\nAsk the owner when you are not sure.", 40, 600, 1);
        $this->rule($to, 'Example: what we do when the power fails', ['nurse', 'centre-owner'], "Look at the fridge first, and write down the time.\nTake the box with the torch from the desk.\nCall the owner after 30 minutes.", 300, 20, 2);
        $this->rule($to, 'Example: when somebody is hurt by a needle', [], "Wash it at once, with water and soap.\nTell the quality lead or the owner now, not at the end of the day.", 9, 700, 0);
        $second = LabMethodVersion::query()->whereIn('method_id', MethodDesk::of('policy')->where('name', 'Example: clean hands')->select('id'))->sole();
        $this->policies->save($second->method_id, 'Example: clean hands', [], $second->words."\nNew: a second rub hangs at the door.", 'A second rub hangs at the door', null, false, $lead, 'policy', []);
    }

    /**
     * @param  array{Centre, StaffMember, StaffMember, array<array-key, StaffMember>}  $to
     * @param  list<string>  $roles
     */
    private function rule(array $to, string $name, array $roles, string $words, int $days, int $until, int $readers): void
    {
        [$centre, $lead, $owner, $people] = $to;
        $draft = DemoQuality::then($days + 1, fn (): LabMethodVersion => $this->policies->save(null, $name, [], $words, '', null, false, $lead, 'policy', $roles));
        $version = DemoQuality::then($days, fn (): LabMethodVersion => $this->policies->approve($draft->id, $draft->refresh()->print(), now()->addDays($days + $until)->toDateString(), $centre, $owner, 'policy'));

        foreach (array_slice(array_values($people), 0, $readers) as $i => $p) {
            DemoQuality::then(max(1, $days - $i - 1), fn () => $this->policies->read($version->id, $p, 'policy'));
        }
    }

    private function risks(Centre $centre, StaffMember $lead, StaffMember $nurse, StaffMember $owner): void
    {
        $add = fn (int $days, string $title, string $plan, int $likely, int $bad, StaffMember $for, int $look): string => DemoQuality::then($days, fn (): string => $this->risks->add(['title' => $title, 'plan' => $plan, 'likely' => $likely, 'bad' => $bad, 'for' => $for->id, 'look' => now()->addDays($days + $look)->toDateString(), 'key' => (string) str()->uuid()], $centre->id, $lead)->id);
        $power = $add(150, 'The power fails and the fridge gets warm', 'A thermometer with an alarm, and a cool box that is ready', 3, 3, $nurse, 60);
        DemoQuality::then(50, fn () => $this->risks->look($power, ['plan' => 'A thermometer with an alarm, a cool box, and a small battery', 'likely' => 3, 'bad' => 2, 'for' => $nurse->id, 'look' => now()->addDays(110)->toDateString(), 'words' => 'The battery held for four hours', 'over' => false], $lead));
        $add(90, 'Only one person knows how the machine is cleaned', 'A second person learns it this month', 2, 2, $lead, -4);
        $add(70, 'Somebody slips on the wet floor at the door', 'A mat, and a sign when it rains', 2, 2, $owner, 45);
        $add(30, 'Files are open on the screen at the desk', 'The screen closes after two minutes', 2, 3, $owner, 30);
        $add(20, 'Water runs out for a day', 'Two tanks, looked at every month', 1, 3, $nurse, 200);
        $over = $add(140, 'The lamp at the car park is broken', 'Call the owner of the building', 3, 1, $owner, 20);
        DemoQuality::then(35, fn () => $this->risks->look($over, ['plan' => 'Call the owner of the building', 'likely' => 1, 'bad' => 1, 'for' => $owner->id, 'look' => now()->addDays(60)->toDateString(), 'words' => 'There is a new lamp', 'over' => true], $lead));
    }

    /** A drawing of a room: boxes on the floor, or on a shelf. No real place. */
    private static function picture(bool $tidy): string
    {
        $p = imagecreatetruecolor(960, 640) ?: throw new RuntimeException('No picture could be drawn.');
        $c = fn (int $r, int $g, int $b): int => (int) imagecolorallocate($p, max(0, min(255, $r)), max(0, min(255, $g)), max(0, min(255, $b)));
        imagefilledrectangle($p, 0, 0, 960, 460, $c(226, 234, 240));
        imagefilledrectangle($p, 0, 460, 960, 640, $c(168, 156, 142));
        imagefilledrectangle($p, 690, 120, 880, 470, $c(120, 146, 168));
        imagefilledellipse($p, 860, 300, 18, 18, $c(240, 220, 130));
        $tidy && imagefilledrectangle($p, 60, 300, 620, 318, $c(120, 88, 60));

        foreach ($tidy ? [[90, 190], [250, 200], [420, 180]] : [[110, 440], [270, 400], [560, 470]] as [$x, $y]) {
            $h = $tidy ? 300 - $y : 130;
            imagefilledrectangle($p, $x, $y, $x + 140, $y + $h, $c(196, 150, 96));
            imagefilledrectangle($p, $x + 60, $y, $x + 80, $y + $h, $c(226, 196, 150));
        }

        ob_start();
        imagejpeg($p, null, 85);

        return (string) ob_get_clean();
    }
}
