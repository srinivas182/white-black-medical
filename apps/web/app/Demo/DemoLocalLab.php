<?php

declare(strict_types=1);

namespace App\Demo;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Identity\Account;
use App\Identity\HqMember;
use App\Identity\Phone;
use App\Lab\LabBench;
use App\Lab\LabBook;
use App\Lab\LabOrder;
use App\Lab\LabPlace;
use App\Lab\LabSample;
use App\Lab\LabSetup;
use App\Lab\LabTest;
use App\Lab\LabWork;
use App\LocalLab\CountryTest;
use App\LocalLab\OutsideFile;
use App\LocalLab\SameTests;
use App\Patients\Patient;
use App\Updates\Update;
use App\Updates\Updates;
use Illuminate\Support\Facades\DB;

/** Common names of three tests, a second laboratory with other names, and one patient with results of both. Values and ranges are made up and say so. */
final readonly class DemoLocalLab
{
    /** Of the tube that waits for its result. The browser test and people who try it type it into a file. */
    public const string TUBE = 'DEMO777777';

    public function __construct(private Updates $updates, private LabSetup $setup, private LabBook $book, private LabBench $bench, private SameTests $same) {}

    public function fill(Centre $centre, StaffMember $owner, Country $country): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");
        $row = Update::query()->firstOrNew(['key' => SameTests::UPDATE], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        $this->updates->forget();
        $kidney = $this->name($country, 'Kidney test (demo)', ['Kidney test', 'Renal profile', 'KFT']);
        $blood = $this->name($country, 'Blood count (demo)', ['Full blood count', 'Haemogram', 'FBC']);
        $this->name($country, 'Sugar (demo)', ['Sugar, fasting', 'Glucose']);
        $vaal = LabPlace::query()->where('name', 'Vaal Laboratory')->sole();
        $new = $this->setup->place(null, 'Karoo Laboratory', false, '053 555 0190', true, $owner);
        $mine = LabTest::query()->where('lab_id', $vaal->id)->get()->keyBy('name');
        $test = fn (string $name, string $tube, string $keep): LabTest => $this->setup->test(null, ['lab_id' => $new->id, 'name' => $name, 'tube' => $tube, 'keep' => $keep, 'hours' => 48, 'prepare' => '', 'alone' => false, 'active' => true, 'careful' => false], $country, $owner);
        $part = fn (string $name, string $unit, string $low, string $high): array => ['name' => $name, 'unit' => $unit, 'kind' => 'number', 'ranges' => [['sex' => 'any', 'low' => $low, 'high' => $high]], 'words' => []];
        $renal = $test('Renal profile', 'gold', 'cold');
        $gram = $test('Haemogram', 'purple', 'room');
        $this->setup->parts($renal, [$part('Demo value K', 'demo-2', '5', '11')], 1440, null, $country, $owner);
        $this->setup->parts($gram, [$part('Demo value H', 'demo', '11', '15')], 1440, null, $country, $owner);
        $this->same->link($mine['Kidney test']->id, $kidney->id, $centre, $owner);
        $this->same->link($renal->id, $kidney->id, $centre, $owner);
        $this->same->link($gram->id, $blood->id, $centre, $owner);

        $patient = Patient::query()->get()->firstWhere('first_name', 'Refilwe');

        if ($patient === null) {
            return;
        }

        $this->out($this->sample($patient, $mine['Kidney test'], $centre, $owner), 'Demo value K', '86', 40, $owner);
        $this->out($this->sample($patient, $renal, $centre, $owner), 'Demo value K', '9.1', 12, $owner);
        $this->sample($patient, $gram, $centre, $owner)->update(['code' => self::TUBE]);
        (new OutsideFile)->forceFill(['lab_id' => $new->id, 'body' => ['number' => 'KL-1180', 'signed' => 'Dr Made-up Person', 'day' => $country->today()->subDays(11)->toDateString(), 'now' => 0, 'look' => [['code' => 'DEMO555111', 'test' => 'Renal profile', 'words' => 'Demo value K comes in another unit. We never convert. Type it from the paper.']]], 'taken' => 6, 'same' => 0, 'look' => 1, 'made_by' => $owner->id, 'created_at' => now()->subDays(11)])->save();
    }

    /** @param  list<string>  $names */
    private function name(Country $country, string $title, array $names): CountryTest
    {
        [$writer, $reader] = array_map(fn (string $n): HqMember => HqMember::query()->firstOrCreate(['account_id' => Account::forPhone(Phone::from($country->test ? Phone::demo($n) : "080000{$n}"))->id], ['name' => $n === '9998' ? 'Made-up Writer' : 'Made-up Reader', 'role' => 'hq-country-manager']), ['9998', '9997']);

        return CountryTest::inUse($country->code)->where('title', $title)->first() ?? CountryTest::create([
            'country' => $country->code, 'title' => $title, 'names' => $names, 'source' => 'Made up for tests', 'made_by' => $writer->id, 'by' => $writer->name,
            'checked_id' => $reader->id, 'checked_by' => $reader->name, 'expert' => 'Made-up Person', 'expert_is' => 'Demo, not a real reader', 'read_on' => now()->toDateString(), 'checked_at' => now(),
        ]);
    }

    private function sample(Patient $p, LabTest $test, Centre $centre, StaffMember $me): LabSample
    {
        $this->book->order($p, ['tests' => [$test->id], 'reason' => 'DEMO: Control', 'urgent' => false, 'in_app' => false, 'by' => 'patient', 'who' => '', 'sure' => true, 'key' => $key = (string) str()->uuid()], $centre, $me);
        $s = LabSample::query()->where('order_id', LabOrder::query()->where('key', $key)->sole()->id)->sole();
        $this->book->check($p, $p->birth_date, [$s->id], $me);
        $s = $this->book->take($s, (string) $s->refresh()->code, false, $me);
        $this->book->pack([$s->id], 'Sipho of the courier', now()->addHours(4), (string) str()->uuid(), $me);
        $this->book->answer($s, 'here', '', '', 'Karoo Laboratory: Nomsa Dube');

        return $s->refresh();
    }

    /** Written straight to the table: the same person cannot type and release. */
    private function out(LabSample $s, string $part, string $value, int $ago, StaffMember $me): void
    {
        $work = LabWork::query()->where('sample_id', $s->id)->sole();
        $parts = LabTest::query()->findOrFail($work->test_id)->parts ?? [];
        $this->bench->type($work, [$parts[0]['key'] => $value], '', '', false, 0, $me);
        $at = now()->subDays($ago);
        $s->update(['taken_at' => $at->copy()->subHours(5), 'here_at' => $at->copy()->subHours(2)]);
        $work->refresh()->update(['state' => 'out', 'released_id' => $work->result_id, 'released_at' => $at, 'first_out_at' => $at, 'came_at' => $at->copy()->subHours(2), 'seen_at' => $at, 'seen_by' => $me->id]);
    }
}
