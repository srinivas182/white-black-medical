<?php

declare(strict_types=1);

namespace App\Demo;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Identity\Phone;
use App\Imaging\ImageAccept;
use App\Imaging\ImageBook;
use App\Imaging\ImageExam;
use App\Imaging\ImageMachine;
use App\Imaging\ImageOrder;
use App\Imaging\ImageSetup;
use App\Patients\Patient;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Updates\Update;
use App\Updates\Updates;
use GdImage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/** A made-up day in a room with machines. The levels of dose are made up too, and say so. */
final readonly class DemoImaging
{
    public function __construct(private Updates $updates, private Team $team, private PatientBook $patients, private ImageSetup $setup, private ImageBook $book) {}

    public function fill(Centre $centre, StaffMember $owner, string $phone): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");
        $row = Update::query()->firstOrNew(['key' => ImageBook::UPDATE], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $row->state === 'done' || $row->fill(['state' => 'running', 'first' => array_values(array_unique([...$row->first, $centre->id]))])->save();
        $this->updates->forget();
        // Only this package has the roles for the machines.
        $centre->update(['package' => 'hospital']);
        $me = $this->team->invite(Phone::from($phone === '' ? '06'.random_int(10_000_000, 99_999_999) : $phone), 'Thandi Radebe', ['radiographer-or-sonographer'], $owner);
        $me->update(['status' => 'active']);
        $machine = fn (string $name, string $kind, string $place, string $unit, string $licence): ImageMachine => $this->setup->machine(null, ['name' => $name, 'kind' => $kind, 'place' => $place, 'dap_unit' => $unit, 'from' => '00:00', 'until' => '23:45', 'licence' => $licence, 'licence_until' => $licence === '' ? null : now()->addMonths(9)->toDateString(), 'active' => true], $me);
        $room = $machine('X-ray room 1', 'xray', 'Ground floor', 'cGy·cm²', 'DEMO-1');
        $sono = $machine('Ultrasound', 'sono', 'Room 4', 'mGy·cm²', '');
        $machine('MRI', 'mri', 'Annex', 'mGy·cm²', '');
        $exam = fn (string $name, string $kind, int $minutes, string $prepare, bool $sided, bool $womb, ?float $level = null): ImageExam => $this->setup->exam(null, ['name' => $name, 'kind' => $kind, 'minutes' => $minutes, 'prepare' => $prepare, 'sided' => $sided, 'womb' => $womb, 'asks' => [], 'level' => $level, 'level_from' => $level === null ? '' : 'Made up for this demo', 'active' => true], $me);
        $chest = $exam('Chest', 'xray', 15, 'Take off chains and a bra with metal', false, false, 110);
        $knee = $exam('Knee', 'xray', 15, '', true, false, 60);
        $hip = $exam('Pelvis and hip', 'xray', 20, '', false, true);
        $belly = $exam('Belly', 'sono', 30, 'Eat nothing for 6 hours. Water is fine', false, false);
        $head = $exam('Head', 'mri', 45, 'Come 30 minutes early, without jewellery', false, false);
        ImageAccept::create(['mark' => $this->setup->mark(), 'accepted_by' => $me->id, 'registration' => 'DR 0000000']);
        $people = [];

        foreach ([['Karabo', 'Maseko', 'female', '1996-02-11'], ['Themba', 'Ndlovu', 'male', '1959-09-30'], ['Zodwa', 'Sithole', 'female', '1971-12-05'], ['Andries', 'Botha', 'male', '1966-07-19'], ['Fatima', 'Adams', 'female', '1988-10-22'], ['Sizwe', 'Mokoena', 'male', '2001-03-08']] as [$first, $last, $sex, $born]) {
            $people[] = $this->patients->register(new PatientDetails($first, $last, $born, $sex, 'none', null, null, 'cash', null), [], 41, $owner);
        }

        $this->past($chest, $knee, $room, $people[1], $owner, $me);
        $order = function (Patient $p, ImageExam $x, string $why, bool $urgent = false, string $side = '') use ($centre, $owner): ImageOrder {
            $made = $this->book->order($p, ['exam' => $x->id, 'side' => $side, 'reason' => $why, 'urgent' => $urgent, 'from' => '', 'fromNumber' => '', 'sure' => true, 'key' => (string) Str::uuid()], $centre, $owner);

            return $made instanceof ImageOrder ? $made : throw new RuntimeException('The demo asked twice.');
        };
        $start = now()->startOfMinute()->addMinutes(15 - (int) now()->format('i') % 15);
        $say = fn (ImageOrder $o, string $odd = ''): string => $this->book->check($o, ['born' => $o->patient->birth_date, 'way' => 'said', 'part' => true, 'answers' => [...array_fill_keys(array_column($this->book->questions($o), 'key'), 'no'), ...($odd === '' ? [] : [$odd => 'unknown'])], 'words' => ''], $me);

        // Made, with a picture. Stopped, because she does not know. Two on the list, two without a time.
        $made = $order($people[3], $knee, 'Fell off a ladder, cannot bend it', side: 'left');
        $this->book->plan($made, $room->id, $start, $me);
        $say($made->refresh());
        $this->book->finish($made, ['exposures' => 3, 'repeats' => 1, 'why' => 'moved', 'dose' => ['dap' => 5.4], 'none' => false, 'held' => 'nobody', 'holder' => '', 'holderFits' => false, 'door' => false, 'note' => 'Could not stretch the leg', 'sure' => true], $me);
        $this->book->addFile($made->refresh(), $this->drawn(), true, $me);
        $stop = $order($people[0], $hip, 'Pain in the hip since a fall');
        $this->book->plan($stop, $room->id, $start->copy()->addMinutes(15), $me);
        $say($stop->refresh(), 'pregnant');
        $this->book->plan($order($people[4], $chest, 'Cough for four weeks'), $room->id, $start->copy()->addMinutes(45), $me);
        $this->book->plan($order($people[2], $belly, 'Pain on the right, under the ribs'), $sono->id, $start->copy()->addMinutes(30), $me);
        $order($people[5], $chest, 'Hit by a car, pain when breathing', true);
        $order($people[1], $head, 'Headache that is new and strong');
    }

    /** Six months, written straight to the table: nobody can make a picture in the past. */
    private function past(ImageExam $chest, ImageExam $knee, ImageMachine $room, Patient $patient, StaffMember $owner, StaffMember $me): void
    {
        for ($i = 1; $i <= 60; $i++) {
            $exam = $i % 3 === 0 ? $knee : $chest;
            $why = [5 => 'moved', 11 => 'place', 18 => 'moved', 26 => 'light', 33 => 'moved', 47 => 'place'][$i] ?? null;
            $at = now()->subDays($i * 2 + 35);
            ImageOrder::create([
                'number' => $i, 'patient_id' => $patient->id, 'exam_id' => $exam->id, 'kind' => 'xray', 'minutes' => 15, 'side' => $exam->sided ? 'right' : '', 'ordered_by' => $owner->id, 'key' => (string) Str::uuid(), 'about' => ['exam' => $exam->name, 'reason' => 'Control', 'from' => '', 'fromNumber' => ''],
                'state' => 'done', 'machine_id' => $room->id, 'starts_at' => $at, 'ends_at' => $at->copy()->addMinutes(15), 'done_by' => $me->id, 'done_at' => $at, 'exposures' => $why === null ? 2 : 3, 'repeats' => $why === null ? 0 : 1, 'repeat_why' => $why, 'dose' => ['dap' => ($exam->sided ? 48 : 118) + $i % 7 * 3], 'done_words' => ['held' => 'nobody', 'holder' => '', 'note' => ''],
            ]);
        }
    }

    /** No real picture of a person: some grey shapes that say what they are. */
    public function drawn(int $shift = 0): string
    {
        $image = imagecreatetruecolor(700, 900);
        $image instanceof GdImage || abort(500);

        foreach ([[350, 200, 150, 420, 150], [350, 700, 135, 420, 140], [350, 420, 230, 150, 175], [350, 500, 215, 120, 165], [440, 380, 90, 110, 200]] as [$x, $y, $w, $h, $g]) {
            imagefilledellipse($image, $x + ($y === 380 ? $shift : 0), $y, $w, $h, (int) imagecolorallocate($image, $g, $g, $g));
        }

        imagestring($image, 5, 240, 860, 'DRAWING FOR A DEMO', (int) imagecolorallocate($image, 255, 255, 255));
        imagestring($image, 5, 40, 40, 'L', (int) imagecolorallocate($image, 255, 255, 255));
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }
}
