<?php

declare(strict_types=1);

namespace App\Demo;

use App\Bills\BillSettings;
use App\Booking\VisitForm;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Connections\CentreConnection;
use App\Country\Country;
use App\Identity\Phone;
use App\Patients\Patient;
use App\Scripts\Prescriber;
use App\StayMedicines\CheckDesk;
use App\StayMedicines\CompareDesk;
use App\StayMedicines\HomeMedicine;
use App\StayMedicines\MedicineOrder;
use App\StayMedicines\MedicineRiskRule;
use App\StayMedicines\OrderDesk;
use App\StayMedicines\RiskDesk;
use App\StayMedicines\StayMedicine;
use App\Updates\Update;
use App\Updates\Updates;
use App\Wards\Stay;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Medicines of a stay. Every name, dose, point and reason is made up. After DemoWardRound.
 *
 * @phpstan-import-type Line from OrderDesk
 */
final readonly class DemoStayMedicines
{
    public function __construct(private Updates $updates, private Team $team, private OrderDesk $orders, private CheckDesk $checks, private CompareDesk $lists, private RiskDesk $risks) {}

    /**
     * @param  string  $phone  Of the hospital pharmacist. Empty: made up
     * @param  bool  $giving  With hours around now, for DemoMedicineRound: signed 10 hours ago
     */
    public function fill(Centre $centre, StaffMember $owner, Country $country, string $phone, bool $giving = false): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");
        $row = Update::query()->firstOrNew(['key' => OrderDesk::UPDATE], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        $this->updates->forget();
        $pharmacist = $this->team->invite($phone === '' ? Phone::madeUp() : Phone::from($phone), 'Palesa Radebe', ['hospital-pharmacist'], $owner);
        $all = StaffMember::query()->orderBy('id')->get();
        [$doctor, $zulu, $grace] = array_map(fn (string $n): StaffMember => $all->firstWhere('name', $n) ?? $owner, ['Dr Lindiwe Khumalo', 'Dr Themba Zulu', 'Sister Grace Moloi']);
        BillSettings::current()->address === null && BillSettings::current()->fill(['address' => "12 Vilakazi Street\nSoweto, 1804"])->save();
        CentreConnection::query()->where('kind', 'sign')->exists() || CentreConnection::create(['kind' => 'sign', 'service' => 'test', 'keys' => ['word' => 'yes'], 'test_ok' => true, 'tested_at' => now()]);

        foreach ([$doctor, $zulu] as $i => $d) {
            Prescriber::query()->updateOrCreate(['staff_member_id' => $d->id], ['details' => ['qualification' => 'MBChB (Demo)', 'registration' => 'MP 000000'.($i + 7), 'practice' => '', 'credential' => "demo-ward-{$i}"]]);
        }

        $stays = Stay::query()->where('state', 'in')->orderBy('in_at')->orderBy('id')->limit(7)->get()->all();

        if (count($stays) < 6) {
            return;
        }

        Patient::query()->whereIn('id', array_map(fn (Stay $s): string => $s->patient_id, $stays))->update(['unchecked' => false]);
        $stays[2]->visit_id === null || VisitForm::query()->updateOrCreate(['visit_id' => $stays[2]->visit_id], ['health' => ['medicines' => '', 'allergies' => 'Samplofen gives a rash', 'more' => '']]);
        $key = fn (): string => (string) str()->uuid();
        $today = $country->today()->toDateString();
        $sign = function (int $i, StaffMember $by, int $ago, array $lines) use ($stays, $centre, &$today): void {
            $this->sign($stays[$i]->id, $by, $ago, $lines, $centre, $today);
        };
        $at = fn (int $hours): int => $hours * 60;
        // The hours of a day before must not fall on yesterday: a line begins today.
        if ($giving) {
            $h = fn (int ...$minutes): array => collect($minutes)->map(fn (int $m): string => now($country->timezone)->addMinutes($m)->format('H:i'))->sort()->values()->all();
            $ago = $at(10);
            $today = now($country->timezone)->subMinutes($ago)->toDateString();
            $sign(0, $doctor, $ago, [['Exampril', '10 mg', 'tablet', '1 tablet', 'mouth', '3', $h(-20)], ['Invental', '5 mg', 'tablet', '1 tablet', 'mouth', '5', $h(125)]]);
            $sign(1, $zulu, $ago, [['Testacillin', '500 mg', 'capsule', '1 capsule', 'mouth', '4', $h(-90, 270)], ['Demozol', '20 mg', 'tablet', '1 tablet', 'mouth', '2', $h(-300)], ['Trialin', '40 mg', 'injection', '1 injection', 'skin', '4', $h(-10)]]);
            $sign(2, $doctor, $ago, [['Samplofen', '200 mg', 'tablet', '1 tablet', 'mouth', '2', 'for pain']]);
            $sign(3, $zulu, $ago, [['Demozol', '20 mg', 'tablet', '1 tablet', 'mouth', '2', $h(-95)], ['Mockamide', '40 mg', 'tablet', '1 tablet', 'mouth', '3', $h(-300, 65)], ['Exampril', '10 mg', 'tablet', '1 tablet', 'mouth', '3', $h(-95)]]);
            // This one is signed now. In the first ten hours of a day "ten hours ago" was yesterday.
            $today = $country->today()->toDateString();
            $sign(5, $doctor, 0, [['Placebix', '1%', 'cream', 'a thin layer', 'on', '1', $h(60, 540)]]);
        } else {
            $sign(0, $doctor, 50, [['Exampril', '10 mg', 'tablet', '1 tablet', 'mouth', '3', ['08:00']], ['Invental', '5 mg', 'tablet', '1 tablet', 'mouth', '5', ['21:00']]]);
            $sign(1, $zulu, 45, [['Testacillin', '500 mg', 'capsule', '1 capsule', 'mouth', '4', ['08:00', '14:00', '20:00']], ['Demozol', '20 mg', 'tablet', '1 tablet', 'mouth', '2', ['07:00']], ['Trialin', '40 mg', 'injection', '1 injection', 'skin', '4', ['18:00']]]);
            $sign(2, $doctor, 25, [['Samplofen', '200 mg', 'tablet', '1 tablet', 'mouth', '2', 'for pain']]);
            $sign(3, $zulu, 70, [['Demozol', '20 mg', 'tablet', '1 tablet', 'mouth', '2', ['07:00']], ['Mockamide', '40 mg', 'tablet', '1 tablet', 'mouth', '3', ['08:00', '12:00']], ['Exampril', '10 mg', 'tablet', '1 tablet', 'mouth', '3', ['08:00']]]);
            $sign(5, $doctor, 0, [['Placebix', '1%', 'cream', 'a thin layer', 'on', '1', ['09:00', '21:00']]]);
        }

        $today = $country->today()->toDateString();
        $of = fn (int $i, string $name): string => StayMedicine::query()->where('stay_id', $stays[$i]->id)->get()->firstOrFail(fn (StayMedicine $m): bool => $m->details['name'] === $name)->id;
        $say = fn (int $i, string $name, int $ago, string $kind, ?string $words = null, ?string $source = null) => $this->past($ago, fn () => $this->checks->say($stays[$i]->id, $of($i, $name), ['kind' => $kind, 'words' => $words, 'source' => $source, 'key' => $key()], $centre, $pharmacist));
        $say(0, 'Exampril', 30, 'fine');
        $say(0, 'Invental', 28, 'ask', 'She took it in the morning at home. Is the evening meant?');
        $say(1, 'Demozol', 20, 'fine');
        $say(1, 'Testacillin', 18, 'dose', '1 capsule twice a day', 'Made-up book of the hospital, page 12');
        $say(3, 'Demozol', 12, 'fine');

        $home = fn (int $i, string $name, string $strength, string $how, string $source) => $this->lists->home($stays[$i]->id, ['name' => $name, 'strength' => $strength, 'how' => $how, 'source' => $source, 'key' => $key()], $grace);
        $home(0, 'Exampril', '10 mg', '1 in the morning', 'box');
        $home(0, 'Invental', '5 mg', '1 in the morning', 'box');
        $home(1, 'Demozol', '20 mg', '1 before breakfast', 'patient');
        $home(1, 'Mockamide', '40 mg', '1 in the morning', 'family');
        $answer = fn (int $i, ?string $home, ?string $medicine, string $is, ?string $words) => $this->lists->answer($stays[$i]->id, ['phase' => 'in', 'home' => $home === null ? null : HomeMedicine::query()->where('stay_id', $stays[$i]->id)->get()->firstOrFail(fn (HomeMedicine $h): bool => $h->details['name'] === $home)->id, 'medicine' => $medicine === null ? null : $of($i, $medicine), 'answer' => $is, 'words' => $words, 'doctor' => null, 'key' => $key()], $centre, $doctor);
        $answer(0, 'Exampril', 'Exampril', 'go', null);
        $answer(0, 'Invental', 'Invental', 'go', null);
        $this->lists->finish($stays[0]->id, ['source' => 'box', 'nothing' => false, 'key' => $key()], $centre, $pharmacist);
        $answer(1, 'Demozol', 'Demozol', 'go', null);

        $draft = $this->lists->ready($stays[1], $country->today())['lines'];
        $words = ['Testacillin' => ['1 capsule in the morning, at noon and in the evening', 'Against the infection'], 'Demozol' => ['1 tablet before breakfast', 'Protects your stomach'], 'Trialin' => ['The nurse gives it to you at 6 in the evening', 'So your blood flows well while you lie']];
        $this->lists->release($stays[1]->id, array_map(fn (array $l): array => ['home' => $l['home'], 'medicine' => $l['medicine'], 'how' => $words[explode(' ', $l['name'])[0]][0], 'for' => 'Made-up example: '.$words[explode(' ', $l['name'])[0]][1]], $draft), $key(), $centre, $pharmacist);

        $this->risks->save(['replaces' => null, 'name' => 'Look first (made-up example)', 'source' => 'Made-up paper of a demo hospital, version 1', 'first' => 5, 'parts' => [['kind' => 'words', 'points' => 4, 'from' => null, 'words' => 'mockamide, trialin'], ['kind' => 'many', 'points' => 2, 'from' => 3, 'words' => ''], ['kind' => 'older', 'points' => 2, 'from' => 70, 'words' => ''], ['kind' => 'list', 'points' => 1, 'from' => null, 'words' => '']]], $pharmacist);
        $this->risks->sign(MedicineRiskRule::query()->whereNull('signed_at')->whereNull('off_at')->sole()->id, 'Clinical lead (demo)', $zulu);
        $this->before(array_values($stays), $centre, $doctor, $pharmacist, $sign, $say, $at);
    }

    /**
     * The days before, for the chart: lines that were stopped since.
     *
     * @param  list<Stay>  $stays
     */
    private function before(array $stays, Centre $centre, StaffMember $doctor, StaffMember $pharmacist, Closure $sign, Closure $say, Closure $at): void
    {
        foreach (range(1, 13) as $day) {
            foreach (range(1, 1 + $day % 4) as $n) {
                $name = "Fillerol {$day} {$n}";
                $sign(4, $doctor, $at(24 * $day) + 90 + $n * 7, [[$name, '1 mg', 'tablet', '1 tablet', 'mouth', '1', ['08:00']]]);
                $say(4, $name, $at(24 * $day) + 20 + $n, $n === 3 || ($day === 5 && $n === 1) ? 'ask' : 'fine', $n === 3 || ($day === 5 && $n === 1) ? 'Made-up question' : null);
                $this->past($at(24 * $day) - 30, fn () => $this->orders->stop($stays[4]->id, StayMedicine::query()->where('stay_id', $stays[4]->id)->whereNull('stopped_at')->get()->firstOrFail(fn (StayMedicine $m): bool => $m->details['name'] === $name)->id, 'Made-up example', $centre, $doctor));
            }
        }
    }

    /** @param  array<array-key, mixed>  $lines  Name, strength, form, amount, way, schedule, and the times or for what it is needed */
    private function sign(string $stay, StaffMember $by, int $ago, array $lines, Centre $centre, string $today): void
    {
        $this->past($ago, function () use ($stay, $by, $ago, $lines, $centre, $today): void {
            $said = ['lines' => array_values(array_map(fn (mixed $l): array => $this->line((array) $l, $today), $lines)), 'replaces' => null, 'allergies' => 'Asked again', 'way' => $ago === 0 ? 'service' : 'paper', 'pin' => '1234', 'reasons' => [], 'key' => (string) str()->uuid()];
            $done = $this->orders->sign($stay, $said, $centre, $by);

            // The doctor has a reason for each warning.
            if (is_array($done)) {
                $done = $this->orders->sign($stay, [...$said, 'reasons' => array_fill_keys(array_column($done, 'id'), 'Made-up example: talked with the patient')], $centre, $by);
            }

            $done instanceof MedicineOrder || throw new RuntimeException('The demo medicines were not signed.');
        });
    }

    /**
     * @param  array<array-key, mixed>  $l
     * @return Line
     */
    private function line(array $l, string $today): array
    {
        $when = $l[6];
        $hours = is_array($when) ? ['kind' => 'times', 'at' => array_values(array_map(strval(...), $when)), 'why' => '', 'most' => null, 'gap' => null] : ['kind' => 'need', 'at' => [], 'why' => (string) $when, 'most' => 4, 'gap' => 6];

        return ['details' => ['name' => (string) $l[0], 'strength' => (string) $l[1], 'form' => (string) $l[2], 'amount' => (string) $l[3], 'spelled' => '', 'way' => (string) $l[4], 'schedule' => (string) $l[5], 'hours' => $hours, 'words' => ''], 'from' => $today, 'until' => null];
    }

    private function past(int $minutes, Closure $work): mixed
    {
        $before = Carbon::getTestNow();

        try {
            $minutes === 0 || Carbon::setTestNow(now()->subMinutes($minutes));

            return $work();
        } finally {
            Carbon::setTestNow($before);
        }
    }
}
