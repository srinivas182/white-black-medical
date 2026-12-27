<?php

declare(strict_types=1);

namespace App\Demo;

use App\Booking\CareLink;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Connections\CentreConnection;
use App\FollowUps\FollowDesk;
use App\Identity\Phone;
use App\Imaging\ImageBook;
use App\Imaging\ImageHands;
use App\Imaging\ImageMachine;
use App\Imaging\ImageOrder;
use App\Imaging\ImageReading;
use App\Imaging\PictureLetter;
use App\Imaging\PictureReport;
use App\NoteHelp\NoteHelper;
use App\Updates\Update;
use App\Updates\Updates;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** A list for the radiologist, on top of DemoImaging. The pictures are drawings, and every report is made up. */
final readonly class DemoReading
{
    private const array WORDS = ['seen' => 'Made-up report for a demo. Everything looks as usual.', 'conclusion' => 'Made-up conclusion: as usual.', 'limits' => '', 'compared' => []];

    public function __construct(private Updates $updates, private Team $team, private ImageBook $book, private ImageHands $hands, private DemoImaging $imaging) {}

    public function fill(Centre $centre, StaffMember $owner, string $phone): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");

        foreach ([ImageReading::UPDATE, FollowDesk::UPDATE, NoteHelper::UPDATE] as $key) {
            $row = Update::query()->firstOrNew(['key' => $key], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
            $row->state === 'done' || $row->fill(['state' => 'running', 'first' => array_values(array_unique([...$row->first, $centre->id]))])->save();
        }

        $this->updates->forget();

        foreach (['viewer', 'notes'] as $kind) {
            CentreConnection::query()->firstOrCreate(['kind' => $kind], ['service' => 'test', 'keys' => ['word' => 'yes'], 'test_ok' => true, 'tested_at' => now()]);
        }

        $me = $this->team->invite(Phone::from($phone), 'Dr Lerato Dube', ['radiologist'], $owner);
        $me->update(['status' => 'active']);
        $second = $this->team->invite(Phone::from('06'.random_int(10_000_000, 99_999_999)), 'Dr Sizwe Ndlovu', ['doctor-and-solo-gp'], $owner);
        $second->update(['status' => 'active']);
        $old = ImageOrder::query()->with(['patient', 'exam'])->whereNull('report_id')->where('state', 'done')->orderBy('number')->get();
        $knee = $old->firstOrFail(fn (ImageOrder $o): bool => $o->patient->first_name === 'Andries');
        $chest = $old->firstOrFail(fn (ImageOrder $o): bool => $o->about['exam'] === 'Chest');
        $knee->update(['reading' => 'wait', 'done_at' => now()->subMinutes(35)]);

        // The same knee, a year ago, with a picture and a report.
        $year = $this->past($knee, $owner, $me, now()->subMonths(13));
        $this->book->addFile($year, $this->imaging->drawn(26), true, $me);
        $this->report($year, $me, now()->subMonths(13)->addHours(5));

        // What was read in the last weeks, faster each week.
        foreach ([[4, 30], [6, 27], [5, 22], [7, 20], [6, 15], [8, 11], [7, 9], [2, 6]] as $week => [$many, $hours]) {
            foreach (range(1, $many) as $i) {
                $day = now()->startOfWeek()->subWeeks(7 - $week)->addDays($i % 4)->addHours(9);
                $day->addHours($hours)->isFuture() || $this->report($this->past($chest, $owner, $me, $day->copy()), $me, $day->copy()->addHours($hours));
            }
        }

        $people = ImageOrder::query()->with('patient')->get()->keyBy(fn (ImageOrder $o): string => $o->patient->first_name);
        // Waits: one that is urgent and late, one since yesterday.
        $this->past($people['Sizwe'], $owner, $me, now()->subMinutes(75), ['urgent' => true, 'reading' => 'wait', 'about' => ['exam' => 'Chest', 'reason' => 'Fell off a horse, pain when breathing', 'from' => '', 'fromNumber' => ''], 'exam_id' => $chest->exam_id, 'side' => '']);
        $this->past($people['Fatima'], $owner, $me, now()->subHours(26), ['reading' => 'wait', 'about' => ['exam' => 'Chest', 'reason' => 'Cough for four weeks', 'from' => 'Dr A. Example', 'fromNumber' => 'DEMO 000'], 'exam_id' => $chest->exam_id, 'side' => '']);
        // Cannot wait, and stands with one doctor.
        $now = $this->past($people['Karabo'], $owner, $me, now()->subMinutes(50), ['about' => ['exam' => 'Pelvis and hip', 'reason' => 'Fall at home', 'from' => '', 'fromNumber' => ''], 'side' => '']);
        $this->report($now, $me, now()->subMinutes(9), ['seen' => 'Made-up report for a demo.', 'conclusion' => 'Made-up finding for a demo that cannot wait.', 'limits' => '', 'compared' => []], true);
        $now->update(['call' => 'open', 'report_seen_at' => null, 'report_seen_by' => null, 'reported_at' => now()->subMinutes(9)]);
        $this->hands->start($now, $centre);

        // Together with --letters there is an account: then the patient sees one too.
        $link = CareLink::query()->where('for_centre_id', $centre->id)->first();

        if ($link !== null) {
            $mine = $this->past($chest, $owner, $me, now()->subDays(2), ['patient_id' => $link->patient_id, 'about' => ['exam' => 'Chest', 'reason' => 'Cough for weeks', 'from' => '', 'fromNumber' => '']]);
            $this->report($mine, $me, now()->subDays(2)->addHours(3));
            PictureLetter::create(['order_id' => $mine->id, 'report_id' => (string) $mine->report_id, 'head' => 'small', 'words' => 'Your lungs look good. The cough will take one or two more weeks. Drink enough and do not smoke. Call us if you get a fever.', 'next' => 'none', 'lang' => 'en', 'whole' => true, 'shown_by' => $owner->id]);
        }
    }

    /** @param  array<string, mixed>  $more */
    private function past(ImageOrder $like, StaffMember $owner, StaffMember $me, Carbon $at, array $more = []): ImageOrder
    {
        return ImageOrder::create([
            'number' => (int) ImageOrder::query()->max('number') + 1, 'patient_id' => $like->patient_id, 'exam_id' => $like->exam_id, 'kind' => 'xray', 'minutes' => 15, 'side' => $like->side, 'ordered_by' => $owner->id, 'key' => (string) Str::uuid(), 'about' => $like->about, 'state' => 'done',
            'machine_id' => ImageMachine::query()->where('kind', 'xray')->value('id'), 'starts_at' => $at, 'ends_at' => $at->copy()->addMinutes(15), 'done_by' => $me->id, 'done_at' => $at, 'exposures' => 2, 'repeats' => 0, 'dose' => ['dap' => 60], 'done_words' => ['held' => 'nobody', 'holder' => '', 'note' => ''], ...$more,
        ]);
    }

    /** @param  ?array{seen: string, conclusion: string, limits: string, compared: list<array{id: string, words: string}>}  $words */
    private function report(ImageOrder $order, StaffMember $me, Carbon $at, ?array $words = null, bool $urgent = false): void
    {
        $report = new PictureReport(['order_id' => $order->id, 'version' => 1, 'body' => $words ?? self::WORDS, 'urgent' => $urgent, 'read_on' => 'viewer', 'signed_by' => $me->id, 'title' => 'Radiologist', 'registration' => 'MP 0000000']);
        $report->forceFill(['created_at' => $at])->save();
        $order->update(['reading' => 'out', 'report_id' => $report->id, 'reported_at' => $at, 'report_seen_at' => $at->copy()->addHour(), 'report_seen_by' => $order->ordered_by]);
    }
}
