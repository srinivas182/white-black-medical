<?php

declare(strict_types=1);

namespace App\Demo;

use App\Bills\BillSettings;
use App\Booking\CareLink;
use App\Care\VitalSigns;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Exchange\ExchangeCall;
use App\Exchange\ExchangeDesk;
use App\Exchange\ExchangeSystem;
use App\Notes\Note;
use App\Notes\NoteOpening;
use App\Patients\Patient;
use App\Scripts\Prescriber;
use App\Scripts\ScriptDesk;
use App\Updates\Update;
use App\Updates\Updates;
use Illuminate\Support\Facades\DB;

/** Three other systems, and a patient with something to read. Goes on top of DemoLetters. No such system exists, and nobody can read: the keys are thrown away. */
final readonly class DemoExchange
{
    public function __construct(private Updates $updates, private ExchangeDesk $desk, private ScriptDesk $scripts) {}

    public function fill(Centre $centre, StaffMember $owner, Country $country): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");
        $row = Update::query()->firstOrNew(['key' => ExchangeDesk::UPDATE], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        $this->updates->forget();
        $today = $country->today();
        $people = Patient::query()->where('unchecked', false)->orderByDesc('file_number')->get()->toBase()->filter(fn (Patient $p): bool => $p->birth_date < $today->copy()->subYears(18)->toDateString())->values();
        $zanele = $people->firstOrFail(fn (Patient $p): bool => $p->first_name === 'Zanele');
        $this->story($zanele, $centre, $owner, $country);
        $make = fn (string $name, string $company, string $why, int $days, string ...$kinds): ExchangeSystem => $this->desk->open(['name' => $name, 'company' => $company, 'why' => $why, 'contact' => 'Demo person, 010 555 0100', 'kinds' => array_values($kinds), 'until' => $today->copy()->addDays($days)->toDateString(), 'agreed_on' => $today->copy()->subDays(20)->toDateString()], $centre, $owner)['system'];
        $hospital = $make('Demo Hospital Records', 'Demo Hospital Group', 'So that their doctors know your story when you are admitted.', 300, 'measured', 'results', 'allergies', 'medicines', 'conditions');
        $clinic = $make('Demo Heart Clinic', 'Demo Heart Clinic, Soweto', 'To see your blood pressure between two visits there.', 9, 'measured', 'allergies');
        $old = $make('Demo Health App', 'Demo App Makers', 'To show your values in their app.', 100, 'measured');
        $yeses = [];

        foreach ($people->reject(fn (Patient $p): bool => $p->id === $zanele->id)->take(9)->values() as $i => $p) {
            $yeses[] = $this->desk->yes($i % 3 === 2 ? $clinic->id : $hospital->id, $p, $i % 2 === 0 ? ['measured', 'allergies'] : ['measured', 'results', 'allergies'], $i % 2 === 0 ? 'paper' : 'here', $centre, $owner);
        }

        $link = CareLink::query()->where('patient_id', $zanele->id)->first();
        $yeses[] = $this->desk->yes($clinic->id, $zanele, ['measured', 'allergies'], 'app', $centre, null, $link);
        $this->desk->stop($old->id, 'The agreement was not signed again', $centre, $owner);

        // The last two weeks.
        foreach ([14, 18, 11, 9, 21, 17, 6, 4, 19, 23, 16, 20, 25, 12] as $day => $many) {
            foreach (range(1, $many) as $i) {
                $yes = $yeses[($day + $i) % count($yeses)];
                $no = $i % 11 === 0;
                (new ExchangeCall)->forceFill([
                    'system_id' => $yes->system_id, 'yes_id' => $no ? null : $yes->id, 'what' => ['Observation', 'Patient', 'Observation', 'AllergyIntolerance', 'DiagnosticReport'][$yes->system_id === $clinic->id ? $i % 4 : $i % 5], 'result' => $no ? 'refused' : 'read',
                    'why' => $no ? ['no yes', 'not allowed', 'no yes', 'odd question'][$day % 4] : null, 'many' => $no ? 0 : 1 + $i % 4, 'ms' => $i === 9 && $day % 5 === 0 ? 2600 : 40 + 13 * ($i % 7), 'created_at' => now()->subDays(13 - $day)->startOfDay()->addHours(6)->addMinutes($i * 4),
                ])->save();
            }
        }
    }

    /** Something of each kind. The words are made up and no advice. */
    private function story(Patient $p, Centre $centre, StaffMember $owner, Country $country): void
    {
        foreach ([[40, 138, 88, 81], [12, 131, 84, 76], [1, 126, 80, 72]] as [$days, $up, $low, $pulse]) {
            VitalSigns::create(['patient_id' => $p->id, 'values' => ['systolic' => $up, 'diastolic' => $low, 'pulse' => $pulse, 'weight' => 71.5, 'awake' => 'alert'], 'taken_at' => now()->subDays($days), 'taken_by' => $owner->id, 'key' => (string) str()->uuid()]);
        }

        $note = Note::create(['patient_id' => $p->id, 'written_by' => $owner->id, 'body' => ['reason' => 'Control', 'think' => 'Demo: a cold. The sugar is better.', 'plan' => 'Come again in 6 months'], 'closed' => false, 'about_day' => $country->today()->subDay()->toDateString(), 'key' => (string) str()->uuid()]);
        NoteOpening::create(['note_id' => $note->id, 'open' => true, 'staff_member_id' => $owner->id]);
        BillSettings::current()->address === null || BillSettings::current()->address === '' ? BillSettings::current()->fill(['address' => "12 Vilakazi Street\nSoweto, 1804"])->save() : null;
        Prescriber::query()->firstOrCreate(['staff_member_id' => $owner->id], ['details' => ['qualification' => 'MBChB (Demo)', 'registration' => 'MP 0000009', 'practice' => '0000009', 'credential' => 'demo-doctor-9']]);
        $this->scripts->sign($p, ['items' => [['name' => 'Exampril', 'strength' => '10 mg', 'form' => 'tablet', 'quantity' => 28, 'how' => '1 in the morning', 'schedule' => '3', 'repeats' => 2]], 'allergies' => 'Penicillin, rash as a child', 'takes' => '', 'address' => '7 Mandela Road, Soweto', 'way' => 'paper', 'pin' => '', 'reasons' => [], 'key' => (string) str()->uuid()], $centre, $owner, $country->today()->subDay());
    }
}
