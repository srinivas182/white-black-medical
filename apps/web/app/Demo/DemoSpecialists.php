<?php

declare(strict_types=1);

namespace App\Demo;

use App\Bills\BillSettings;
use App\Booking\CareLink;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Eyes\EyeBook;
use App\Eyes\EyeTest;
use App\Eyes\GlassesOrder;
use App\Eyes\GlassesScript;
use App\Identity\Account;
use App\Identity\Phone;
use App\Patients\Patient;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Prices\Payer;
use App\Prices\PriceBook;
use App\Prices\Service;
use App\Scripts\Prescriber;
use App\Teeth\DentalItem;
use App\Teeth\DentalPlan;
use App\Teeth\ToothBook;
use App\Therapy\TherapyBook;
use App\Therapy\TherapyExercise;
use App\Therapy\TherapyPlan;
use App\Therapy\TherapySession;
use App\Therapy\TherapyTick;
use App\Updates\Update;
use App\Updates\Updates;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Made-up teeth, eyes and therapy. The owner gets the three roles, so one person can show all of it. */
final readonly class DemoSpecialists
{
    public function __construct(private Updates $updates, private PriceBook $prices, private PatientBook $patients, private ToothBook $teeth, private EyeBook $eyes, private TherapyBook $therapy) {}

    /** @param  string  $phone  Of a patient who sees it in the app. Empty: nobody */
    public function fill(Centre $centre, StaffMember $owner, Country $country, string $phone): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");

        foreach ([ToothBook::UPDATE, EyeBook::UPDATE, TherapyBook::UPDATE] as $key) {
            $row = Update::query()->firstOrNew(['key' => $key], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
            $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        }

        $this->updates->forget();
        $owner->update(['roles' => ['centre-owner', 'dentist-and-oral-hygienist', 'optometrist', 'allied-health-therapist']]);
        Prescriber::query()->updateOrCreate(['staff_member_id' => $owner->id], ['details' => ['qualification' => 'BOptom', 'registration' => 'OP 0012345', 'practice' => '', 'credential' => '']]);
        BillSettings::current()->fill(['address' => "12 Vilakazi Street\nSoweto, 1804"])->save();
        $today = $country->today();
        $services = [];

        foreach (['Tooth filling' => 780, 'Root filling' => 3_450, 'Crown' => 6_900, 'Take out a tooth' => 690, 'Clean teeth' => 560, 'Therapy session' => 480] as $name => $rand) {
            $services[$name] = Service::create(['name' => $name, 'kind' => 'treatment', 'minutes' => 30, 'vat_kind' => 'exempt']);

            foreach ([Payer::Cash, Payer::MedicalAid] as $payer) {
                $this->prices->set($services[$name], $payer, $rand * 100, $today->toDateString(), null, $country, $owner);
            }
        }

        $all = Patient::query()->get()->keyBy(fn (Patient $p): string => $p->first_name);
        // Without a visit, so somebody has to call. Together with care programmes they are there already.
        $grace = $all['Grace'] ?? $this->patients->register(new PatientDetails('Grace', 'Naidoo', '1959-10-02', 'female', 'none', null, Phone::demo('0122'), 'cash', null, 'yes'), [], 40, $owner);
        $zanele = $all['Zanele'] ?? $this->patients->register(new PatientDetails('Zanele', 'Dube', '1991-04-17', 'female', 'none', null, $phone === '' ? Phone::demo('0120') : (string) Phone::from($phone), 'cash', null, 'yes'), [], 40, $owner);

        if ($phone !== '') {
            $person = Account::forPhone(Phone::from($phone))->people()->firstOrCreate(['relation' => 'self'], ['first_name' => 'Zanele', 'last_name' => 'Dube', 'birth_date' => '1991-04-17']);
            CareLink::create(['person_id' => $person->id, 'for_centre_id' => $centre->id, 'patient_id' => $zanele->id, 'checked_at' => now(), 'sees_all' => true]);
        }

        $this->mouths($centre, $owner, $country, $all['Johan'], $grace, $zanele, $services, $phone !== '');
        $this->glasses($centre, $owner, $country, $all['Ayesha'], $all['Johan'], $grace, $zanele);
        $this->exercises($owner, $country, $all['Lerato'], $all['Sipho'], $zanele);
    }

    /** @param  array<string, Service>  $services */
    private function mouths(Centre $centre, StaffMember $me, Country $country, Patient $johan, Patient $grace, Patient $zanele, array $services, bool $inApp): void
    {
        $id = fn (): string => (string) str()->uuid();

        foreach ([[$johan, [[18, 'missing', []], [36, 'filling', ['O']], [46, 'crown', []], [26, 'decay', ['O', 'D']], [15, 'broken', ['B']], [38, 'unborn', []]]], [$grace, [[16, 'missing', []], [47, 'loose', []], [11, 'filling', ['M']], [35, 'decay', ['O']]]], [$zanele, [[36, 'decay', ['O']], [37, 'watch', ['O']], [48, 'broken', []], [26, 'filling', ['O', 'M']]]]] as [$patient, $marks]) {
            foreach ($marks as [$tooth, $what, $sides]) {
                $this->teeth->mark($patient, $tooth, $what, $sides, '', $id(), $me);
            }
        }

        $plan = /** @param  list<array{0: int, 1: ?int, 2: list<string>, 3: string, 4?: string}>  $items */ function (Patient $p, string $title, array $items) use ($me, $id, $services): DentalPlan {
            return $this->teeth->plan($p, null, ['title' => $title, 'other' => 'Wait and look again in six months. The hole will grow and can begin to hurt.', 'risks' => 'The tooth can be sensitive for some days. A deep hole can still need a root filling later.'], array_values(array_map(fn (array $i): array => ['step' => $i[0], 'tooth' => $i[1], 'surfaces' => $i[2], 'job' => $i[3], 'words' => $i[4] ?? '', 'service' => $services[['filling' => 'Tooth filling', 'root' => 'Root filling', 'crown' => 'Crown', 'out' => 'Take out a tooth', 'clean' => 'Clean teeth'][$i[3]]]->id], $items)), $id(), $me);
        };
        $yes = function (DentalPlan $p, Patient $who) use ($centre, $country, $me): void {
            $total = (int) array_sum($this->teeth->prices($p, $who, $country));
            $this->teeth->offer($p, $total, false, $centre, $me);
            $this->teeth->answer($p, true, ['by' => 'patient', 'who' => $who->first_name, 'way' => 'desk', 'because' => ''], $total, $country, $me);
        };
        $yes($plan($johan, 'Two holes and a cleaning', [[1, null, [], 'clean'], [1, 26, ['O', 'D'], 'filling'], [2, 15, [], 'crown', 'The colour of the tooth beside it']]), $johan);
        $yes($plan($grace, 'Lower back teeth', [[1, 35, ['O'], 'filling'], [2, 47, [], 'out']]), $grace);
        $first = DentalItem::query()->whereHas('plan', fn ($q) => $q->where('patient_id', $johan->id))->where('step', 1)->orderBy('position')->firstOrFail();
        $this->teeth->done($first, null, '', $id(), $country, $me);
        $offer = $plan($zanele, 'One hole and the wisdom tooth', [[1, 36, ['O'], 'filling'], [2, 48, [], 'out', 'It is broken and cannot be kept']]);
        $this->teeth->offer($offer, (int) array_sum($this->teeth->prices($offer, $zanele, $country)), $inApp, $centre, $me);

        // Work of the last months, so the charts have something to show. Only lines, no marks in the chart.
        $old = DentalPlan::query()->forceCreate(['patient_id' => $johan->id, 'state' => 'ended', 'about' => ['title' => 'Earlier work', 'other' => 'None.', 'risks' => 'None.'], 'total_cents' => 0, 'answered_at' => $country->today()->subMonthsNoOverflow(5)->utc(), 'answer' => ['by' => 'patient', 'who' => 'Johan', 'way' => 'desk', 'because' => ''], 'made_by' => $me->id, 'key' => $id(), 'created_at' => $country->today()->subMonthsNoOverflow(5)->utc()]);

        foreach ([5 => 7, 4 => 9, 3 => 6, 2 => 11, 1 => 12] as $ago => $many) {
            for ($i = 0; $i < $many; $i++) {
                DentalItem::create(['patient_id' => $johan->id, 'plan_id' => $old->id, 'step' => 1, 'position' => $i, 'about' => ['tooth' => 14, 'surfaces' => [], 'job' => ['filling', 'clean', 'filling', 'out', 'filling', 'root', 'clean'][$i % 7], 'words' => ''], 'state' => 'done', 'price_cents' => 0, 'done_on' => $country->today()->startOfMonth()->subMonths($ago)->addDays($i * 2)->toDateString(), 'done_by' => $me->id]);
            }
        }
    }

    private function glasses(Centre $centre, StaffMember $me, Country $country, Patient $ayesha, Patient $johan, Patient $grace, Patient $zanele): void
    {
        $today = $country->today();
        $eye = fn (string $plain, string $sphere, string $cylinder, string $axis, string $add, string $half): array => ['plain' => $plain, 'sphere' => $sphere, 'cylinder' => $cylinder, 'axis' => $axis, 'add' => $add, 'best' => '6/6', 'half' => $half, 'height' => $add === '' ? '' : '18'];
        $test = fn (Patient $p, array $r, array $l, int $ago): EyeTest => EyeTest::query()->forceCreate(['patient_id' => $p->id, 'tested_on' => $today->copy()->subDays($ago)->toDateString(), 'body' => ['reason' => 'Sees badly far away', 'right' => $r, 'left' => $l, 'words' => ''], 'made_by' => $me->id, 'key' => (string) str()->uuid(), 'created_at' => now()->subDays($ago)]);
        $script = fn (Patient $p, EyeTest $t, string $kind, string $lens): GlassesScript => $this->eyes->sign($p, $t->id, ['kind' => $kind, 'lens' => $lens, 'extras' => 'Coating against scratches', 'advice' => 'Wear them all day', 'months' => 12, 'way' => 'paper', 'pin' => '', 'inApp' => true, 'key' => (string) str()->uuid()], $centre, $me);
        $order = fn (GlassesScript $s, string $frame, int $due): GlassesOrder => $this->eyes->order($s, ['frame' => $frame, 'from' => 'Vaal Lens Laboratory', 'words' => ''], $today->copy()->addDays(max(0, $due))->toDateString(), (string) str()->uuid(), $country, $me);

        foreach ([[1080, '-1.00', '-0.75'], [700, '-1.50', '-1.25'], [340, '-1.75', '-1.50']] as [$ago, $r, $l]) {
            $test($ayesha, $eye('6/18', $r, '-0.50', '175', '', '31'), $eye('6/12', $l, '-0.25', '10', '', '30.5'), $ago);
        }

        $late = $order($script($ayesha, $test($ayesha, $eye('6/24', '-2.25', '-0.50', '175', '', '31'), $eye('6/18', '-1.75', '-0.50', '10', '', '30.5'), 12), 'far', 'Clear plastic 1.6'), 'Black round frame 48', 0);
        $late->update(['ordered_on' => $today->copy()->subDays(12)->toDateString(), 'due_on' => $today->copy()->subDays(3)->toDateString()]);
        $here = $order($script($johan, $test($johan, $eye('6/9', '+1.00', '', '', '+2.25', '33'), $eye('6/9', '+1.25', '-0.50', '90', '+2.25', '32.5'), 8), 'all', 'Clear plastic 1.5, long corridor'), 'Brown square frame 54', 2);
        $this->eyes->move($here, 'here', false, '', '', $centre, $me);
        $order($script($zanele, $test($zanele, $eye('6/12', '-1.25', '', '', '', '30'), $eye('6/12', '-1.00', '-0.25', '80', '', '30'), 5), 'far', 'Clear plastic 1.5'), 'Blue frame 50', 6);
        $test($grace, $eye('6/12', '+1.75', '-0.75', '95', '+2.50', '30'), $eye('6/18', '+2.00', '-0.50', '85', '+2.50', '30'), 1);

        foreach ([5 => 14, 4 => 17, 3 => 12, 2 => 19, 1 => 21] as $ago => $many) {
            for ($i = 0; $i < $many; $i++) {
                $day = $today->copy()->startOfMonth()->subMonths($ago)->addDays($i);
                // Only days: old tests of a person who is not here any more.
                EyeTest::query()->forceCreate(['patient_id' => (string) str()->uuid(), 'tested_on' => $day->toDateString(), 'body' => ['reason' => 'Demo', 'right' => $eye('', '', '', '', '', ''), 'left' => $eye('', '', '', '', '', ''), 'words' => ''], 'made_by' => $me->id, 'key' => (string) str()->uuid(), 'created_at' => $day]);
            }
        }
    }

    private function exercises(StaffMember $me, Country $country, Patient $lerato, Patient $sipho, Patient $zanele): void
    {
        $today = $country->today();

        foreach ([
            [$lerato, 'physio', 'Knee stiff after an operation six weeks ago.', 'Walk up the stairs without help', 'Bend of the knee', 'degrees', 55, 120, 10, 6, [55, 68, 80, 91, 99], [6, 5, 5, 3, 3], 0],
            [$sipho, 'occupational', 'Weak right hand after a stroke.', 'Hold a cup and drink', 'Grip', 'kg', 6, 20, 12, 5, [6, 7.5, 9], [2, 2, 3], 11],
            [$zanele, 'physio', 'Pain in the lower back since two months, worse when sitting.', 'Sit through a working day', 'Time of sitting without pain', 'minutes', 20, 120, 6, 6, [20, 35], [6, 4], 0],
        ] as [$patient, $kind, $problem, $goal, $measure, $unit, $start, $target, $sessions, $stopAt, $values, $pains, $silent]) {
            $plan = $this->therapy->start($patient, ['kind' => $kind, 'problem' => $problem, 'goal' => $goal, 'measure' => $measure, 'unit' => $unit, 'start' => (float) $start, 'target' => (float) $target], ['by' => 'patient', 'because' => ''], $sessions, $stopAt, true, (string) str()->uuid(), $country, $me);
            $plan->forceFill(['created_at' => $today->copy()->subDays(7 * count($values))->utc()])->saveQuietly();

            foreach ($values as $i => $value) {
                TherapySession::query()->forceCreate(['patient_id' => $patient->id, 'plan_id' => $plan->id, 'day' => $today->copy()->subDays(7 * (count($values) - $i) - 1)->toDateString(), 'body' => ['value' => (float) $value, 'pain' => $pains[$i] ?? null, 'words' => 'Moved and stretched. Went through the exercises together.'], 'made_by' => $me->id, 'key' => (string) str()->uuid(), 'created_at' => now()]);
            }

            $made = [];

            foreach ($kind === 'physio' ? [['Slow bend', 'Lie on your back. Slide one heel to your body until it pulls a little. Hold it, then slide back.', '10 times, hold 5 seconds'], ['Bridge', 'Lie on your back, knees bent. Lift your hips slowly, and lower them slowly.', '8 times, twice'], ['Short walk', 'Walk on flat ground. Stop when it hurts more than at the start.', '10 minutes']] : [['Squeeze the ball', 'Hold the soft ball. Press slowly, and let go slowly.', '10 times, twice'], ['Pick up coins', 'Put five coins from the table into a cup, one by one.', '3 rounds']] as [$title, $how, $amount]) {
                $made[] = TherapyExercise::create(['patient_id' => $patient->id, 'plan_id' => $plan->id, 'about' => ['title' => $title, 'how' => $how, 'amount' => $amount], 'days' => [], 'from_on' => $today->copy()->subDays(20)->toDateString(), 'made_by' => $me->id]);
            }

            for ($ago = 13; $ago >= $silent; $ago--) {
                foreach ($made as $n => $e) {
                    if (($ago * 3 + $n) % 5 !== 0) {
                        TherapyTick::query()->forceCreate(['patient_id' => $patient->id, 'plan_id' => $plan->id, 'exercise_id' => $e->id, 'day' => $today->copy()->subDays($ago)->toDateString(), 'body' => ['state' => 'done', 'pain' => 2 + ($ago + $n) % 3, 'note' => ''], 'key' => (string) str()->uuid(), 'at' => $today->copy()->subDays($ago)->addHours(8)->utc(), 'created_at' => now()]);
                    }
                }
            }
        }

        // One of them hurt yesterday.
        $plan = TherapyPlan::query()->where('patient_id', $lerato->id)->sole();
        $this->therapy->tick($plan, TherapyExercise::query()->where('plan_id', $plan->id)->oldest('id')->firstOrFail()->id, $today->copy()->subDay()->toDateString(), 'part', 7, 'It hurt behind the knee, so I stopped.', (string) str()->uuid(), Carbon::now(), $country);
    }
}
