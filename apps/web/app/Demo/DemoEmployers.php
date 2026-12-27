<?php

declare(strict_types=1);

namespace App\Demo;

use App\Bills\BillSettings;
use App\Booking\CareLink;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Employers\Employer;
use App\Employers\EmployerDay;
use App\Employers\EmployerDesk;
use App\Employers\EmployerInvoice;
use App\Employers\EmployerPerson;
use App\Employers\EmployerSeat;
use App\Employers\EmployerWorker;
use App\Employers\FitDesk;
use App\Employers\GroupDesk;
use App\Employers\InvoiceDesk;
use App\Finance\Months;
use App\Identity\Phone;
use App\Patients\Patient;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Scripts\Prescriber;
use App\Updates\Update;
use App\Updates\Updates;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Two employers with groups, papers and invoices. Every company, person and decision is made up. Together with --letters, a patient with an account has a paper to read. */
final readonly class DemoEmployers
{
    public function __construct(private Updates $updates, private EmployerDesk $desk, private GroupDesk $groups, private FitDesk $fit, private InvoiceDesk $invoices, private PatientBook $patients) {}

    /** @param  string  $phone  Of the person at the employer. Empty: somebody made up */
    public function fill(Centre $centre, StaffMember $owner, Country $country, string $phone): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");
        $row = Update::query()->firstOrNew(['key' => EmployerDesk::UPDATE], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        $this->updates->forget();
        BillSettings::current()->fill(['address' => "12 Vilakazi Street\nSoweto, 1804", 'bank_details' => "Demo Bank, branch 000000\nAccount 000 000 000"])->save();
        Prescriber::query()->firstOrCreate(['staff_member_id' => $owner->id], ['details' => ['qualification' => 'MBChB (Demo)', 'registration' => 'MP 0000009', 'practice' => '0000009', 'credential' => 'demo-doctor-9']]);
        $today = $country->today();
        $in = fn (int $days): string => $today->copy()->addDays($days)->toDateString();
        $about = fn (string $name, string $contact, int $until): array => ['name' => $name, 'contact' => $contact, 'address' => "4 Demo Street\nJohannesburg, 2001", 'vat_number' => null, 'agreed_on' => $in(-150), 'until' => $in($until), 'pay_days' => 30, 'checks' => [['name' => 'Health check for work', 'cents' => 45_000, 'vat_kind' => 'standard'], ['name' => 'Check for drivers', 'cents' => 62_000, 'vat_kind' => 'standard']]];
        $builders = $this->desk->open($about('Demo Builders', 'Nomsa Zulu, 010 555 0130', 200), $centre, $owner);
        $buses = $this->desk->open($about('Demo Bus Lines', 'Jan Botha, 010 555 0131', 20), $centre, $owner);
        $person = $this->desk->invite($builders->id, Phone::from($phone === '' ? '06'.random_int(10_000_000, 99_999_999) : $phone), 'Nomsa Zulu', $centre, $owner);

        $names = [['Sipho', 'Dube', 'Driver'], ['Anna', 'Smit', 'Office'], ['Themba', 'Khoza', 'Works on roofs'], ['Lindiwe', 'Moyo', 'Welder'], ['Peter', 'Adams', 'Driver'], ['Grace', 'Baloyi', 'Cook'], ['Johan', 'Nel', 'Electrician'], ['Zodwa', 'Sithole', 'Works on roofs'], ['Musa', 'Mabaso', 'Bricklayer'], ['Karen', 'Louw', 'Office'], ['Tebogo', 'Phiri', 'Bricklayer'], ['Sizwe', 'Cele', 'Welder']];
        $this->groups->addWorkers($builders->id, array_map(fn (array $n, int $i): array => ['name' => "{$n[0]} {$n[1]}", 'number' => (string) (1040 + $i), 'job' => $n[2], 'phone' => null], $names, array_keys($names)), $centre);
        $this->groups->addWorkers($buses->id, array_map(fn (string $n, int $i): array => ['name' => $n, 'number' => 'B'.($i + 1), 'job' => 'Bus driver', 'phone' => null], ['David Mokoena', 'Elias Maluleke', 'Fikile Zondo', 'Gert Venter'], range(0, 3)), $centre);
        $workers = EmployerWorker::query()->where('employer_id', $builders->id)->get()->sortBy('staff_number')->values();
        $drivers = EmployerWorker::query()->where('employer_id', $buses->id)->get()->sortBy('staff_number')->values();

        foreach ($workers->take(9) as $i => $w) {
            [$first, $last] = explode(' ', $w->name, 2);
            $file = $this->patients->register(new PatientDetails($first, $last, (1975 + $i * 2).'-03-1'.($i % 9), $i % 2 === 0 ? 'male' : 'female', 'none', null, null, 'cash', null), [], 40, $owner);
            $w->update(['patient_id' => $file->id]);
        }

        // Somebody with an own account, and a paper that nobody has read yet.
        $link = CareLink::query()->where('for_centre_id', $centre->id)->where('sees_all', true)->oldest()->first();
        $zanele = $link === null ? null : Patient::query()->find($link->patient_id);
        $zanele === null || EmployerWorker::create(['employer_id' => $builders->id, 'name' => $zanele->name(), 'staff_number' => '1060', 'job' => 'Drives a fork-lift', 'patient_id' => $zanele->id]);

        $month = Carbon::parse(Months::of($today->toDateString()));

        foreach ([4 => 6, 3 => 8, 2 => 7, 1 => 9] as $ago => $many) {
            $day = $this->day($builders, $month->copy()->subMonthsNoOverflow($ago)->addDays(9)->toDateString(), 0, $owner);
            $this->came($day, $workers->take($many)->all(), $ago % 2 === 0 ? 1 : 0, $owner);
        }

        $this->came($this->day($buses, $month->copy()->subMonthNoOverflow()->addDays(12)->toDateString(), 1, $owner), $drivers->all(), 1, $owner);

        foreach ([3, 2] as $ago) {
            $first = $month->copy()->subMonthsNoOverflow($ago)->toDateString();
            $invoice = $this->invoices->make($builders->id, $first, $centre, $owner);
            $made = Carbon::parse($first)->addMonthNoOverflow()->addDays(2);
            EmployerInvoice::query()->whereKey($invoice->id)->update(['day' => $made->toDateString(), 'due_on' => $made->copy()->addDays(30)->toDateString(), ...($ago === 3 ? ['paid_on' => $made->copy()->addDays(21)->toDateString(), 'paid_by' => $owner->id] : [])]);
        }

        // What a doctor decided. No reason stands anywhere.
        $say = [['fit', '', 300], ['fit', '', null], ['limits', 'No work above 2 metres, no ladders', 60], ['fit', '', 12], ['unfit', '', 9], ['fit', '', null], ['limits', 'No lifting above 10 kg', 30], ['fit', '', 200]];

        foreach ($say as $i => [$kind, $limits, $days]) {
            $paper = $this->fit->sign($workers[$i]->id, ['key' => (string) str()->uuid(), 'kind' => $kind, 'limits' => $limits, 'until' => $days === null ? null : $in($days), 'replaces' => null], $centre, $owner);
            $i === 5 || $this->fit->yes($paper->id, $i % 2 === 0 ? 'paper' : 'here', $centre, $owner);
        }

        if ($zanele !== null) {
            $mine = EmployerWorker::query()->where(['employer_id' => $builders->id, 'patient_id' => $zanele->id])->sole();
            $this->fit->sign($mine->id, ['key' => (string) str()->uuid(), 'kind' => 'limits', 'limits' => 'No work at night', 'until' => $in(90), 'replaces' => null], $centre, $owner);
        }

        $this->fit->looked(array_values($this->fit->shown($builders->id)->limit(3)->pluck('id')->map(fn (mixed $id): string => (string) $id)->all()), $person, $centre);

        // Today, and two weeks from now.
        $now = $this->day($builders, $today->toDateString(), 0, $owner);
        $this->groups->book($builders->id, $now->id, array_values($workers->slice(8, 4)->map(fn (EmployerWorker $w): string => $w->id)->all()), 'employer', $centre);
        $next = $this->day($builders, $in(14), 0, $owner);
        $this->groups->book($builders->id, $next->id, array_values($workers->take(3)->map(fn (EmployerWorker $w): string => $w->id)->all()), 'employer', $centre);
        EmployerPerson::query()->whereKey($person->id)->update(['invited_at' => now()]);
    }

    private function day(Employer $e, string $day, int $check, StaffMember $owner): EmployerDay
    {
        return EmployerDay::create(['employer_id' => $e->id, 'day' => $day, 'starts' => '08:00', 'ends' => '11:00', 'minutes' => 20, 'at_once' => 1, 'place' => $check === 0 ? 'there' : 'here', 'address' => $check === 0 ? '4 Demo Street, Johannesburg' : null, 'check_name' => $e->checks[$check]['name'], 'cents' => $e->checks[$check]['cents'], 'vat_kind' => 'standard', 'made_by' => $owner->id]);
    }

    /** @param  array<int, EmployerWorker>  $workers */
    private function came(EmployerDay $day, array $workers, int $missed, StaffMember $owner): void
    {
        foreach (array_values($workers) as $i => $w) {
            EmployerSeat::create(['day_id' => $day->id, 'worker_id' => $w->id, 'at' => $day->times()[$i], 'state' => $i >= count($workers) - $missed ? 'missed' : 'came', 'booked_by' => 'employer', 'marked_at' => Carbon::parse($day->day)->addHours(7), 'marked_by' => $owner->id]);
        }
    }
}
