<?php

declare(strict_types=1);

namespace App\Demo;

use App\Booking\CareLink;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Collecting\BagHand;
use App\Collecting\CarryDesk;
use App\Collecting\KeepLimit;
use App\Collecting\Pickup;
use App\Collecting\PickupDesk;
use App\Country\Country;
use App\Identity\Account;
use App\Identity\Phone;
use App\Lab\LabBag;
use App\Lab\LabBench;
use App\Lab\LabBook;
use App\Lab\LabOrder;
use App\Lab\LabPlace;
use App\Lab\LabSample;
use App\Lab\LabSetup;
use App\Lab\LabTest;
use App\Lab\LabWork;
use App\Patients\Patient;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Safety\WorkPaper;
use App\Updates\Update;
use App\Updates\Updates;
use Illuminate\Support\Facades\DB;

/** Together with DemoLab: visits, bags with a temperature, and results of another laboratory. Every number is invented and comes from no handbook. */
final readonly class DemoOutside
{
    public function __construct(private Updates $updates, private LabBook $book, private LabSetup $setup, private CarryDesk $carry, private PatientBook $patients) {}

    /** @param  string  $phone  Of a patient who is visited today. Empty: nobody */
    public function fill(Centre $centre, StaffMember $owner, Country $country, string $phone): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");

        foreach ([LabBench::UPDATE, PickupDesk::UPDATE] as $key) {
            $row = Update::query()->firstOrNew(['key' => $key], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
            $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        }

        $this->updates->forget();
        $lab = LabPlace::query()->where('name', 'Vaal Laboratory')->sole();
        $this->carry->limit($lab->id, 'cold', 2, 8, $country, $owner);
        $this->carry->limit($lab->id, 'room', 15, 25, $country, $owner);
        $tests = LabTest::query()->where('lab_id', $lab->id)->get()->keyBy('name');
        $number = fn (string $name, string $unit, string $low, string $high, string $callLow, string $callHigh): array => ['name' => $name, 'unit' => $unit, 'kind' => 'number', 'ranges' => [['sex' => 'any', 'low' => $low, 'high' => $high, 'callLow' => $callLow, 'callHigh' => $callHigh]], 'words' => []];
        $this->setup->parts($tests['Kidney test'], [$number('Demo value K', 'demo', '50', '110', '', '500')], 1440, null, $country, $owner);
        $this->setup->parts($tests['Full blood count'], [$number('Demo value H', 'demo', '12', '16', '7', '')], 1440, null, $country, $owner);
        $taker = StaffMember::query()->get()->first(fn (StaffMember $m): bool => in_array('sample-collector', $m->roles, true)) ?? $owner;
        WorkPaper::create(['staff_member_id' => $taker->id, 'kind' => 'hpcsa', 'title' => null, 'number' => 'DEMO PH 1', 'ends_on' => $country->today()->addMonths(8)->toDateString()]);
        $people = [];

        foreach ([['Nomvula', 'Sithole', 'female', '1948-05-21'], ['Petrus', 'Nel', 'male', '1941-01-08'], ['Refilwe', 'Tau', 'female', '1988-11-30']] as $i => [$first, $last, $sex, $born]) {
            $people[] = $this->patients->register(new PatientDetails($first, $last, $born, $sex, 'none', null, Phone::demo('030'.$i), 'cash', null), [], 41, $owner);
        }

        // Today: one now, one later, and one who asked for another day.
        $this->order($people[0], [$tests['Kidney test']->id, $tests['Full blood count']->id], $centre, $owner);
        $this->order($people[1], [$tests['Kidney test']->id], $centre, $owner);
        $today = $country->today()->toDateString();
        $visit = fn (Patient $p, string $day, string $from, string $until, string $address, string $careful, ?string $wish = null): Pickup => Pickup::create(['patient_id' => $p->id, 'staff_member_id' => $taker->id, 'day' => $day, 'from' => $from, 'until' => $until, 'about' => ['address' => $address, 'careful' => $careful], 'wish' => $wish, 'made_by' => $owner->id, 'key' => (string) str()->uuid()]);
        // A time of at most five hours, around now.
        $hour = (int) now()->setTimezone($country->timezone)->format('G');
        $visit($people[0], $today, sprintf('%02d:00', $hour), $hour >= 21 ? '23:59' : sprintf('%02d:00', $hour + 3), '4 Demo Street, Vanderbijlpark. The green gate', 'A dog. The daughter opens');
        $visit($people[1], $country->today()->addDay()->toDateString(), '08:00', '10:00', 'Flat 12, Demo Court, Vereeniging', 'He hears badly. Ring twice', 'Thursday would be better, my son is here then');
        if ($phone !== '') {
            $person = Account::forPhone(Phone::from($phone))->people()->create(['first_name' => 'Nomvula', 'last_name' => 'Sithole', 'birth_date' => '1948-05-21', 'relation' => 'self']);
            CareLink::create(['person_id' => $person->id, 'for_centre_id' => $centre->id, 'patient_id' => $people[0]->id, 'checked_at' => now(), 'sees_all' => true]);
        }

        $this->past($people[2], $taker, $owner, $country);

        // A bag that got too warm, and one that has arrived.
        $warm = $this->bag($this->take($people[2], [$tests['Kidney test']->id], $centre, $owner), 'Sipho of the courier', $owner);
        $this->carry->packed($warm, 5.0, null, $centre, $owner);
        $this->carry->hand($warm->id, 'carry', '', 'Lindiwe of the courier', 11.5, null, (string) str()->uuid(), null);

        // The laboratory has these. One is late, one is typed and needs a second person, one is out.
        foreach ([['Full blood count', 60, '13.1'], ['Kidney test', 20, null], ['Kidney test', 9, null]] as [$name, $hours, $value]) {
            $s = $this->take($people[2], [$tests[$name]->id], $centre, $owner);
            $bag = $this->bag($s, 'Sipho of the courier', $owner);
            $this->carry->packed($bag, $name === 'Kidney test' ? 4.5 : 20.0, null, $centre, $owner);
            $this->book->answer($s, 'here', '', '', 'Vaal Laboratory: Nomsa Dube');
            LabSample::query()->whereKey($s->id)->update(['taken_at' => now()->subHours($hours + 3), 'here_at' => now()->subHours($hours)]);
            LabWork::query()->where('sample_id', $s->id)->update(['came_at' => now()->subHours($hours), 'due_at' => now()->subHours($hours - 24), ...($value === null ? [] : ['state' => 'off'])]);
        }

        $this->bagsOfBefore($lab, $people[2], $tests['Kidney test'], $owner);
    }

    /** @param  list<string>  $tests */
    private function order(Patient $p, array $tests, Centre $centre, StaffMember $me): LabOrder
    {
        $made = $this->book->order($p, ['tests' => $tests, 'reason' => 'DEMO: Control', 'urgent' => false, 'in_app' => true, 'by' => 'patient', 'who' => '', 'sure' => true, 'key' => (string) str()->uuid()], $centre, $me);

        return $made instanceof LabOrder ? $made : LabOrder::query()->latest('number')->firstOrFail();
    }

    /** @param  list<string>  $tests */
    private function take(Patient $p, array $tests, Centre $centre, StaffMember $me): LabSample
    {
        $s = LabSample::query()->where('order_id', $this->order($p, $tests, $centre, $me)->id)->firstOrFail();
        $this->book->check($p, $p->birth_date, [$s->id], $me);

        return $this->book->take($s, (string) $s->refresh()->code, false, $me);
    }

    private function bag(LabSample $s, string $carrier, StaffMember $me): LabBag
    {
        return $this->book->pack([$s->id], $carrier, now()->addHours(4), (string) str()->uuid(), $me);
    }

    /** Written straight to the table: nobody can go to a visit in the past. */
    private function past(Patient $p, StaffMember $taker, StaffMember $owner, Country $country): void
    {
        for ($i = 1; $i <= 40; $i++) {
            $at = $country->today()->subDays($i * 4)->addHours(9)->utc();
            $state = [6 => 'away', 17 => 'no', 29 => 'away'][$i] ?? 'done';
            (new Pickup)->forceFill(['patient_id' => $p->id, 'staff_member_id' => $i % 3 === 0 ? $owner->id : $taker->id, 'day' => $at->toDateString(), 'from' => '08:00', 'until' => '10:00', 'state' => $state, 'about' => ['address' => 'Demo Street 1', 'careful' => ''], 'way_at' => $at->copy()->subMinutes(20), 'door_at' => $at, 'ended_at' => $at->copy()->addMinutes(15), 'in_time' => $i % 7 !== 0, 'tubes' => $state === 'done' ? 2 : 0, 'made_by' => $owner->id, 'key' => (string) str()->uuid()])->save();
        }
    }

    private function bagsOfBefore(LabPlace $lab, Patient $p, LabTest $test, StaffMember $me): void
    {
        $limit = KeepLimit::query()->where(['lab_id' => $lab->id, 'keep' => 'cold'])->sole();
        $order = LabOrder::query()->where('patient_id', $p->id)->firstOrFail();

        for ($i = 1; $i <= 12; $i++) {
            $at = now()->subDays($i * 9);
            $bag = LabBag::create(['lab_id' => $lab->id, 'keep' => 'cold', 'code' => 'OLDBAG'.$i, 'carrier' => 'Sipho of the courier', 'sent_at' => $at, 'expected_at' => $at->copy()->addHours(4), 'here_at' => $at->copy()->addHours(3), 'packed_by' => $me->id, 'key' => (string) str()->uuid(), 'watch' => $i % 6 === 0 ? 'seen' : '', 'watch_words' => $i % 6 === 0 ? 'DEMO: Nomsa Dube said that they are still good' : null, 'watch_by' => $i % 6 === 0 ? $me->id : null, 'watch_at' => $i % 6 === 0 ? $at : null]);
            $degrees = $i % 6 === 0 ? 10.5 : 4.0 + $i / 10;
            (new BagHand)->forceFill(['bag_id' => $bag->id, 'key' => (string) str()->uuid(), 'step' => 'lab', 'giver' => 'Sipho of the courier', 'taker' => 'Vaal Laboratory: Nomsa Dube', 'degrees' => $degrees, 'low' => $limit->low, 'high' => $limit->high, 'warmth' => $degrees > $limit->high ? 'warm' : 'ok', 'created_at' => $at->copy()->addHours(3)])->save();
            $sample = LabSample::create(['order_id' => $order->id, 'patient_id' => $p->id, 'lab_id' => $lab->id, 'tests' => ['Kidney test'], 'test_ids' => [$test->id], 'tube' => 'gold', 'keep' => 'cold', 'hours' => 48, 'state' => 'here', 'code' => 'OLB'.str_pad((string) $i, 7, '0', STR_PAD_LEFT), 'taken_by' => $me->id, 'taken_at' => $at, 'bag_id' => $bag->id, 'here_at' => $at->copy()->addHours(3)]);
            LabWork::create(['sample_id' => $sample->id, 'patient_id' => $p->id, 'test_id' => $test->id, 'test' => 'Kidney test', 'outside' => true, 'ordered_by' => $me->id, 'urgent' => false, 'careful' => false, 'state' => 'off', 'came_at' => $at->copy()->addHours(3), 'first_out_at' => $at->copy()->addHours(20 + $i * 2), 'seen_at' => now()]);
        }
    }
}
