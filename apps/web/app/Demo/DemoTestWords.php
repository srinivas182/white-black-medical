<?php

declare(strict_types=1);

namespace App\Demo;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Lab\LabTest;
use App\Plain\PlainDesk;
use App\TestWords\ReaderDesk;
use App\TestWords\TestTextRead;
use App\TestWords\TestTextStuck;
use App\TestWords\TestWordDesk;
use App\TestWords\TestWordRules;
use App\TestWords\WordReader;
use App\Updates\Update;
use App\Updates\Updates;
use Illuminate\Support\Carbon;

/** Ready words about tests, with a doctor who does not exist. Goes on top of DemoLetters. Nothing that is signed here counts on a live system. */
final readonly class DemoTestWords
{
    public function __construct(private Updates $updates, private TestWordDesk $desk, private TestWordRules $rules, private ReaderDesk $readers, private PlainDesk $plain) {}

    public function fill(Centre $centre, StaffMember $owner): void
    {
        $row = Update::query()->firstOrNew(['key' => TestWordDesk::UPDATE], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        $this->updates->forget();
        // The texts are the same for all centres, so they are filled once.
        WordReader::query()->exists() || $this->texts();

        // Only what has exactly the same name. The rest waits for the doctor of the centre.
        $names = $this->desk->names();

        foreach (LabTest::query()->whereIn('name', ['Kidney and salts', 'Sugar'])->get() as $test) {
            $parts = [];

            foreach ($test->parts ?? [] as $p) {
                isset($names[mb_strtolower($p['name'])]) && $parts[$p['key']] = $names[mb_strtolower($p['name'])];
            }

            $this->plain->ready($test, $test->name === 'Sugar' ? 'sugar' : null, $parts, $owner);
        }
    }

    public function texts(): void
    {
        $this->readers->invite('doctor', 'Dr Thabo Example', 'TEST 000 001', '', 'Demo');
        $this->readers->invite('speaker', 'Nomsa Example', '', 'zu', 'Demo');
        $doctor = WordReader::query()->where('kind', 'doctor')->firstOrFail();
        $keys = array_keys($this->rules->drafts());

        // Three weeks of reading.
        foreach (array_slice($keys, 0, 32) as $i => $key) {
            $this->at(16 - intdiv($i, 2), fn () => $this->desk->answer($key, 'yes', '', $this->desk->all()[$key]['mark'], $doctor));
        }

        $all = $this->desk->all();
        $this->desk->answer('psa', 'no', 'Say that a raised value has many causes, so that nobody is frightened.', $all['psa']['mark'], $doctor);
        // Made better after patients said so. Patients read the signed words until a doctor has signed these.
        $old = $all['haemoglobin'];
        $this->better();
        $this->desk->write('haemoglobin', 'Haemoglobin is the red part of your blood. It carries oxygen from your lungs to your whole body.', $old['why'], $old['mark'], 'Demo');
        $all = $this->desk->all();

        foreach (['egfr' => ['word', 'word', 'word', 'what', 'word', 'long', 'word'], 'creatinine' => ['word', 'what', 'word', 'word'], 'platelets' => ['what', 'what'], 'troponin' => ['word', 'long'], 'sugar' => ['what']] as $key => $whys) {
            foreach ($whys as $i => $why) {
                TestTextStuck::query()->forceCreate(['text_key' => $key, 'mark' => $all[$key]['mark'], 'lang' => 'en', 'why' => $why, 'print' => hash('sha256', "demo {$key} {$i}"), 'created_at' => now()->subDays(3 * $i + 1)]);
            }
        }
    }

    /** Signed, made better, and signed again five days ago. So there is a before and an after. */
    public function better(): void
    {
        $doctor = WordReader::query()->where('kind', 'doctor')->oldest()->first();
        $now = $this->desk->all()['sodium'];

        if ($doctor === null || $now['state'] !== 'signed' || TestTextRead::query()->where(['text_key' => 'sodium', 'answer' => 'yes'])->distinct()->count('mark') > 1) {
            return;
        }

        $this->at(5, function () use ($now, $doctor): void {
            $mark = $this->desk->write('sodium', 'Sodium is a salt in your blood. It helps your body to keep the right amount of water.', $now['why'], $now['next']['mark'] ?? $now['mark'], 'Demo');
            $this->desk->answer('sodium', 'yes', '', $mark, $doctor);
        });
    }

    private function at(int $days, callable $work): void
    {
        $now = Carbon::getTestNow();
        Carbon::setTestNow(Carbon::now()->subDays($days));

        try {
            $work();
        } finally {
            Carbon::setTestNow($now);
        }
    }
}
