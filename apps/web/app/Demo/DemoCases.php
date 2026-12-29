<?php

declare(strict_types=1);

namespace App\Demo;

use App\Booking\CareLink;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Identity\Account;
use App\Identity\Phone;
use App\Updates\Update;
use App\Updates\Updates;
use App\Wards\AdmissionDesk;
use App\Wards\CaseAsk;
use App\Wards\CaseCount;
use App\Wards\CaseDesk;
use App\Wards\PriceDesk;
use App\Wards\Stay;
use App\Wards\StayItem;
use App\Wards\StayList;
use Illuminate\Support\Facades\DB;

/** Days that end today, open questions, a no, and costs that were told. Everything is made up. After DemoStayPrices. */
final readonly class DemoCases
{
    public function __construct(private Updates $updates, private CaseDesk $desk, private AdmissionDesk $admissions, private PriceDesk $prices) {}

    /** @param  string  $phone  Phone of the patient who hears the costs. Empty: nobody */
    public function fill(Centre $centre, StaffMember $owner, Country $country, string $phone): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");

        foreach ([CaseDesk::UPDATE, 'follow-ups'] as $key) {
            $row = Update::query()->firstOrNew(['key' => $key], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
            $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        }

        $this->updates->forget();
        $case = StaffMember::query()->get()->firstWhere('name', 'Carl Case') ?? $owner;
        $doctor = StaffMember::query()->get()->firstWhere('name', 'Dr Themba Zulu') ?? $owner;
        $today = $country->today();
        $day = fn (int $n): string => $today->copy()->addDays($n)->toDateString();
        $key = fn (): string => (string) str()->uuid();
        $stays = Stay::query()->with('patient')->where('state', 'in')->orderBy('in_at')->orderBy('id')->limit(6)->get()->all();

        foreach (array_slice($stays, 0, 5) as $s) {
            $s->patient->update(['payer' => 'medical_aid', 'medical_aid' => ['scheme' => 'Test Aid Fast', 'plan' => '', 'member' => 'TEST-'.$s->number, 'dependant' => '01']]);
        }

        // Ends today; ends tomorrow, and asked; a no; over since yesterday; nobody has asked yet; pays alone.
        foreach ([0, 1, 0, -1] as $i => $left) {
            isset($stays[$i]) && $this->admissions->permission($this->admissions->open(null, $stays[$i]->id)->id, ['state' => 'yes', 'number' => 'TEST-A'.($i + 1), 'until' => $day($left), 'days' => null, 'who' => 'Made-up name', 'words' => null, 'place' => 'General ward'], $key(), $case);
        }

        if (count($stays) < 4) {
            return;
        }

        $ask = fn (Stay $s, int $until, string $why): CaseAsk => $this->desk->ask($s->id, ['way' => 'portal', 'until' => $day($until), 'who' => 'Made-up name', 'number' => 'TEST-Q'.$s->number, 'words' => $why, 'key' => $key()], $country, $case);
        $ask($stays[1], 4, 'Made-up example: the wound needs more time.');
        $no = $ask($stays[2], 3, 'Made-up example: cannot walk alone yet.');
        $this->desk->answer($stays[2]->id, $no->id, ['state' => 'no', 'until' => null, 'days' => null, 'number' => 'TEST-N1', 'who' => 'Made-up name', 'words' => 'Made-up reason', 'place' => null, 'next' => 'Dr Zulu calls the doctor of the medical aid', 'nextDay' => $day(0), 'key' => $key()], $case);
        $this->desk->need($stays[0]->id, $doctor->id, 'Why are three more days needed?', $day(0), $key(), $centre, $case);
        $list = StayList::query()->where(['state' => 'agreed', 'scheme' => 'Test Aid Fast'])->first();
        $list === null ?: $this->costs($stays[0], $list, $day(3), $centre, $country, $case);

        if ($phone !== '') {
            $p = $stays[0]->patient;
            $person = Account::forPhone(Phone::from($phone))->people()->firstOrCreate(['relation' => 'self'], ['first_name' => $p->first_name, 'last_name' => $p->last_name, 'birth_date' => $p->birth_date]);
            CareLink::create(['person_id' => $person->id, 'for_centre_id' => $centre->id, 'patient_id' => $p->id, 'checked_at' => now(), 'sees_all' => true]);
        }

        $this->desk->talk($stays[0]->id, 'The patient and his son', 'Made-up example: explained what the medical aid pays, and that the doctors send their own bill.', $key(), $case);
        $this->desk->paper($stays[0]->id, [['label' => 'Stay', 'text' => "Number {$stays[0]->number}"], ['label' => 'Given until now', 'text' => "Until {$day(0)}"]], $key(), $case);
    }

    private function costs(Stay $s, StayList $list, string $end, Centre $centre, Country $country, StaffMember $case): void
    {
        $spent = CaseDesk::spent($s, $country)['nights'];
        $now = [];

        foreach (StayItem::query()->where(['active' => true, 'unit' => 'night'])->whereNotNull('ward_id')->get() as $i) {
            isset($spent[(string) $i->ward_id]) && $now[$i->id] = $spent[(string) $i->ward_id];
        }

        if ($now === [] || CaseCount::query()->where('stay_id', $s->id)->exists() || ! $this->prices->on($centre)) {
            return;
        }

        $first = array_key_first($now);
        $this->desk->count($s->id, ['list' => $list->id, 'end' => $end, 'now' => $now, 'then' => [...$now, $first => $now[$first] + 3], 'least' => 0, 'most' => 150_000, 'words' => 'Doctors who send their own bill.', 'key' => (string) str()->uuid()], $centre, $case);
    }
}
