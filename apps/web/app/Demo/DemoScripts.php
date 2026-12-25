<?php

declare(strict_types=1);

namespace App\Demo;

use App\Bills\BillSettings;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Connections\CentreConnection;
use App\Country\Country;
use App\Patients\Patient;
use App\Scripts\Dispensing;
use App\Scripts\Prescriber;
use App\Scripts\Prescription;
use App\Scripts\ScriptDesk;
use App\Scripts\ScriptQuestion;
use RuntimeException;

/** Prescriptions of the last weeks for a demo centre. All medicines are invented. */
final readonly class DemoScripts
{
    /** Name, strength, form, how many, how, schedule, repeats */
    private const array SETS = [
        [['Exampril', '10 mg', 'tablet', 28, '1 in the morning', '3', 5]],
        [['Testacillin', '500 mg', 'capsule', 15, '1 three times a day, until all are used', '4', 0], ['Demozol syrup', '5 mg', 'syrup', 100, '5 ml at night', '2', 0]],
        [['Samplofen', '200 mg', 'tablet', 30, '1 with food when it hurts, at most 3 a day', '2', 1]],
        [['Trialone cream', '1%', 'cream', 30, 'Thin layer, twice a day', '4', 0]],
        [['Invental', '5 mg', 'tablet', 30, '1 at night', '5', 2]],
    ];

    public function __construct(private ScriptDesk $desk) {}

    public function fill(Centre $centre, StaffMember $owner, Country $country): void
    {
        BillSettings::current()->fill(['address' => "12 Vilakazi Street\nSoweto, 1804"])->save();
        CentreConnection::create(['kind' => 'sign', 'service' => 'test', 'keys' => ['word' => 'yes'], 'test_ok' => true, 'tested_at' => now()]);
        CentreConnection::create(['kind' => 'medicines', 'service' => 'test', 'keys' => ['word' => 'yes'], 'test_ok' => true, 'tested_at' => now()]);

        foreach (StaffMember::query()->oldest('id')->get()->filter(fn (StaffMember $m): bool => in_array('doctor-and-solo-gp', $m->roles, true))->values() as $i => $doctor) {
            Prescriber::create(['staff_member_id' => $doctor->id, 'details' => ['qualification' => 'MBChB (Demo)', 'registration' => 'MP 000000'.($i + 1), 'practice' => '000000'.($i + 1), 'credential' => "demo-doctor-{$i}"]]);
        }

        $patients = Patient::query()->orderBy('file_number')->get();
        $today = $country->today();

        foreach ([[50, 0], [44, 1], [38, 2], [31, 3], [26, 0], [24, 4], [17, 1], [12, 2], [9, 3], [5, 4], [3, 1], [1, 2], [0, 0]] as $n => [$ago, $set]) {
            $patient = $patients[$n === 12 ? $patients->count() - 1 : $n % $patients->count()] ?? throw new RuntimeException('No patients.');
            $script = $this->desk->sign($patient, [
                'items' => array_map(fn (array $i): array => array_combine(['name', 'strength', 'form', 'quantity', 'how', 'schedule', 'repeats'], $i), self::SETS[$set]),
                'allergies' => $n % 3 === 0 ? 'Penicillin' : 'Asked, none known', 'takes' => '', 'address' => '7 Mandela Road, Soweto', 'way' => 'service', 'pin' => '1234', 'reasons' => [], 'key' => (string) str()->uuid(),
            ], $centre, $owner, $today->copy()->subDays($ago));

            if ($script instanceof Prescription && ! in_array($n, [3, 9, 11, 12], true)) {
                foreach (self::SETS[$set] as $k => $item) {
                    Dispensing::create(['prescription_id' => $script->id, 'item' => $k, 'key' => (string) str()->uuid(), 'details' => ['amount' => (string) $item[3], 'pharmacy' => 'Demo Pharmacy, Soweto', 'pharmacist' => 'Palesa Mokoena', 'registration' => 'P 00001', 'note' => '']]);
                }
            }

            $n === 11 && $script instanceof Prescription && ScriptQuestion::create(['prescription_id' => $script->id, 'key' => (string) str()->uuid(), 'details' => ['words' => 'We have only 400 mg. May I give half a tablet?', 'pharmacy' => 'Demo Pharmacy, Soweto', 'pharmacist' => 'Palesa Mokoena', 'phone' => '011 555 0177']]);
        }
    }
}
