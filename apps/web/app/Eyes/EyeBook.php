<?php

declare(strict_types=1);

namespace App\Eyes;

use App\Bills\BillSettings;
use App\Booking\BookingSettings;
use App\Care\CareBook;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Look\Looks;
use App\Patients\Patient;
use App\Refusal;
use App\Scripts\Prescriber;
use App\Scripts\ScriptDesk;
use App\Specialists\SpecialistBook;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Eye tests, prescriptions for glasses, and the glasses that are ordered with them.
 *
 * @phpstan-import-type Eye from EyeTest
 */
final readonly class EyeBook
{
    public const string UPDATE = 'eyes';

    public function __construct(private EyeRules $rules, private SpecialistBook $book, private ScriptDesk $desk, private Looks $looks) {}

    /**
     * @param  array{reason: string, right: Eye, left: Eye, words: string}  $body
     * @return EyeTest|list<string> Doubts that need a second look first
     */
    public function test(Patient $patient, array $body, string $day, ?string $corrects, string $why, bool $looked, string $key, Country $country, StaffMember $me): EyeTest|array
    {
        $first = EyeTest::query()->where('key', $key)->first();

        if ($first !== null) {
            return $first;
        }

        $wrong = $this->rules->mistakes($body);
        $wrong === [] || throw ValidationException::withMessages($wrong);
        $day > $country->today()->toDateString() && throw ValidationException::withMessages(['day' => 'This day has not come yet.']);
        $old = $corrects === null ? null : $this->newest($patient, $corrects);
        $old !== null && GlassesScript::query()->where('test_id', $old->id)->whereNull('stopped_at')->where('ends_on', '>=', $country->today()->toDateString())->exists() && throw new Refusal('There is a good prescription from this test. Stop it first, then correct the test.');
        $before = EyeTest::query()->whereIn('patient_id', CareBook::files($patient))->whereNotIn('id', EyeTest::query()->whereNotNull('corrects_id')->select('corrects_id'))->when($corrects !== null, fn ($q) => $q->whereKeyNot($corrects))->where('tested_on', '<=', $day)->orderByDesc('tested_on')->orderByDesc('id')->first();
        $doubts = $this->rules->doubts($body, $before?->body);

        if ($doubts !== [] && ! $looked) {
            return $doubts;
        }

        $test = EyeTest::create(['patient_id' => $patient->id, 'tested_on' => $day, 'body' => $body, 'corrects_id' => $old?->id, 'why' => $old === null ? null : $why, 'made_by' => $me->id, 'key' => $key]);
        $this->book->wrote('eyes', $patient, ($old === null ? 'Eye test' : "Eye test corrected: {$why}").($doubts === [] ? '' : '. Looked again at: '.implode(' ', $doubts)), $me);

        return $test;
    }

    /** @param  array{kind: string, lens: string, extras: string, advice: string, months: int, way: string, pin: string, inApp: bool, key: string}  $said */
    public function sign(Patient $patient, string $testId, array $said, Centre $centre, StaffMember $me): GlassesScript
    {
        $first = GlassesScript::query()->where('key', $said['key'])->first();

        if ($first !== null) {
            return $first;
        }

        $patient->unchecked && throw new Refusal('First check who this is.');
        $prescriber = (Prescriber::of($me->id) ?? throw new Refusal('First fill in your registration number.'))->details;
        $country = Country::of($centre->country);
        $today = $country->today();
        $this->desk->mustBeRegistered($me, $today);
        $address = BillSettings::current()->address ?? throw new Refusal('The address of the centre is missing. The owner fills it in under Settings.');
        $test = $this->newest($patient, $testId);
        ['right' => $r, 'left' => $l] = $test->body;
        $r['sphere'] === '' && $l['sphere'] === '' && throw new Refusal('This test has no strength for glasses.');
        ($r['half'] === '' || $l['half'] === '') && throw new Refusal('Measure the distance from the nose to each pupil first. Without it the glasses can be wrong. Correct the test and add it.');
        $said['kind'] !== 'far' && $r['add'] === '' && $l['add'] === '' && throw new Refusal('For near you need the strength for near. Correct the test, or choose glasses for far.');
        in_array($said['kind'], ['two', 'all'], true) && ($r['height'] === '' || $l['height'] === '') && throw new Refusal('Lenses with two parts need the height for each eye. Correct the test and add it.');
        // Board Notice 373 of 2022: a prescription is less than one year old, counted from the test.
        $until = Carbon::parse($test->tested_on)->addMonthsNoOverflow($said['months'])->subDay();
        $until->toDateString() < $today->toDateString() && throw new Refusal('This test is too old for a new prescription. Test the eyes again.');
        $document = json_encode([
            'centre' => $this->looks->of($centre)->name(), 'address' => $address, 'phone' => BookingSettings::current()->phone, 'prescriber' => ['name' => $me->name, 'qualification' => $prescriber['qualification'], 'registration' => $prescriber['registration']],
            'patient' => ['name' => $patient->name(), 'birthDate' => $patient->birth_date], 'tested' => $test->tested_on, 'day' => $today->toDateString(), 'until' => $until->toDateString(),
            'right' => $r, 'left' => $l, 'kind' => $said['kind'], 'lens' => $said['lens'], 'extras' => $said['extras'], 'advice' => $said['advice'],
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        [$signed, $seal] = $said['way'] === 'paper' ? ['paper', null] : $this->desk->seal($document, $prescriber['credential'], $said['pin']);

        return DB::transaction(function () use ($patient, $test, $said, $centre, $me, $document, $signed, $seal, $today, $until): GlassesScript {
            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["glasses:{$centre->id}"]);
            $script = GlassesScript::create([
                'patient_id' => $patient->id, 'number' => (int) GlassesScript::query()->max('number') + 1, 'test_id' => $test->id, 'document' => $document, 'signed' => $signed, 'seal' => $seal === null ? null : json_encode($seal, JSON_THROW_ON_ERROR),
                'day' => $today->toDateString(), 'ends_on' => $until->toDateString(), 'signed_by' => $me->id, 'in_app' => $said['inApp'], 'key' => $said['key'],
            ]);
            $this->book->wrote('eyes', $patient, "Prescription for glasses {$script->number}", $me);

            return $script;
        });
    }

    public function stop(GlassesScript $script, string $why, StaffMember $me): void
    {
        DB::transaction(function () use ($script, $why, $me): void {
            $now = GlassesScript::query()->with('patient')->lockForUpdate()->findOrFail($script->id);
            $now->stopped_at === null || throw new Refusal('Somebody has stopped it already.');
            $now->update(['stopped_at' => now(), 'stopped_by' => $me->id, 'stopped_because' => $why]);
            $this->book->wrote('eyes', $now->patient, "Prescription for glasses {$now->number} stopped. {$why}", $me);
        });
    }

    /** @param  array{frame: string, from: string, words: string}  $about */
    public function order(GlassesScript $script, array $about, string $due, string $key, Country $country, StaffMember $me): GlassesOrder
    {
        $today = $country->today();
        $script->state($today->toDateString()) === 'good' || throw new Refusal('This prescription is not good any more. Glasses need a good one.');
        $due < $today->toDateString() && throw ValidationException::withMessages(['due' => 'This day is over.']);
        $due > $today->copy()->addDays((int) $this->rules->eyes['orderDays'])->toDateString() && throw ValidationException::withMessages(['due' => "Choose a day within {$this->rules->eyes['orderDays']} days."]);
        $order = GlassesOrder::query()->firstOrCreate(['key' => $key], ['patient_id' => $script->patient_id, 'script_id' => $script->id, 'about' => $about, 'ordered_on' => $today->toDateString(), 'due_on' => $due, 'made_by' => $me->id]);
        $order->wasRecentlyCreated && $this->book->wrote('eyes', $script->patient, "Glasses ordered with prescription {$script->number}", $me);

        return $order;
    }

    /** @return bool Did a message go out? */
    public function move(GlassesOrder $order, string $to, bool $measured, string $words, string $due, Centre $centre, StaffMember $me): bool
    {
        $country = Country::of($centre->country);
        $today = $country->today()->toDateString();
        $patient = DB::transaction(function () use ($order, $to, $measured, $words, $due, $today, $me): Patient {
            $now = GlassesOrder::query()->with('patient')->lockForUpdate()->findOrFail($order->id);
            $may = ['ordered' => ['here', 'cancelled'], 'here' => ['ready', 'ordered', 'cancelled'], 'ready' => ['collected', 'ordered', 'cancelled'], 'collected' => ['ordered'], 'cancelled' => []];
            in_array($to, $may[$now->state], true) || throw new Refusal('Somebody has changed this order already. Look at it again.');
            // Finished glasses can be wrong. So nobody hears "ready" before somebody has measured them.
            $to === 'ready' && ! $measured && throw new Refusal('First measure both lenses and compare them with the prescription, then tick the box.');
            in_array($to, ['ordered', 'cancelled'], true) && mb_strlen($words) < 3 && throw ValidationException::withMessages(['words' => 'Say why in a few words.']);
            $to === 'ordered' && $due < $today && throw ValidationException::withMessages(['due' => 'Choose the new day.']);
            $now->update(['state' => $to, 'collected_on' => $to === 'collected' ? $today : null, ...($to === 'ordered' ? ['due_on' => $due] : []), ...($words === '' ? [] : ['about' => [...$now->about, 'words' => $words]])]);
            $this->book->wrote('eyes', $now->patient, ['here' => 'Glasses came in', 'ready' => 'Both lenses measured, they fit the prescription', 'collected' => 'Glasses collected', 'ordered' => 'Glasses sent back', 'cancelled' => 'Order cancelled'][$to].($words === '' ? '' : ". {$words}"), $me);

            return $now->patient;
        });

        return $to === 'ready' && $this->book->tell($patient, 'order_here', ['centre' => $this->looks->of($centre)->name()]);
    }

    private function newest(Patient $patient, string $id): EyeTest
    {
        $test = EyeTest::query()->whereIn('patient_id', CareBook::files($patient))->findOrFail($id);
        EyeTest::query()->where('corrects_id', $test->id)->exists() && throw new Refusal('Somebody corrected this test. Look at the newest one.');

        return $test;
    }
}
