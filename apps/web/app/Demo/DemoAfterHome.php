<?php

declare(strict_types=1);

namespace App\Demo;

use App\AfterHome\AfterDesk;
use App\AfterHome\AfterLine;
use App\AfterHome\AfterRule;
use App\AfterHome\AfterRuleDesk;
use App\AfterHome\NextDesk;
use App\AfterHome\NextDoor;
use App\AfterHome\NextLook;
use App\AfterHome\NextReport;
use App\Booking\CareLink;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\GoingHome\HomePaper;
use App\Http\Controllers\Centre\DeathController;
use App\Identity\Account;
use App\Identity\Phone;
use App\Patients\Patient;
use App\Updates\Update;
use App\Updates\Updates;
use App\Wards\BedTime;
use App\Wards\Stay;
use Illuminate\Support\Facades\DB;

/** Some days after going home. After DemoGoingHome. Every question, thing and medical word is invented, and no doctor has read them. */
final readonly class DemoAfterHome
{
    public function __construct(private Updates $updates, private AfterRuleDesk $rules, private NextDesk $next) {}

    /** @param  string  $phone  Of somebody else who is at home again. Empty: the patient with the phone of the day */
    public function fill(Centre $centre, StaffMember $owner, Country $country, string $phone = ''): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");

        foreach ([AfterDesk::UPDATE, DeathController::UPDATE] as $key) {
            $row = Update::query()->firstOrNew(['key' => $key], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
            $row->state === 'done' || in_array($centre->id, $row->first, true) || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        }

        $this->updates->forget();
        $all = StaffMember::query()->where('status', 'active')->orderBy('id')->get();
        $nurse = $all->firstWhere('name', 'Sister Grace Moloi') ?? $owner;
        $doctor = $all->firstWhere('name', 'Dr Lindiwe Khumalo') ?? $owner;
        $writer = $all->firstWhere('name', 'Thandi Mokoena') ?? $nurse;
        $this->rules->save(['days' => 2, 'tries' => 3, 'readDays' => 3, 'questions' => [
            ['key' => 'q1', 'words' => 'Example: do you feel worse than on the day you went home?', 'look' => 'yes'], ['key' => 'q2', 'words' => 'Example: do you have all your medicines?', 'look' => 'no'], ['key' => 'q3', 'words' => 'Example: does somebody help you at home?', 'look' => ''],
        ]], $writer);
        $this->rules->sign(AfterRule::query()->sole()->id, $doctor);
        // The patient with the phone went home three days ago.
        $mine = HomePaper::query()->whereNotNull('signed_at')->whereNull('off_at')->whereIn('stay_id', Stay::query()->where('state', 'in')->select('id'))->orderBy('created_at')->orderBy('id')->skip($phone === '' ? 0 : 1)->first();

        if ($mine === null) {
            return;
        }

        $stay = Stay::query()->findOrFail($mine->stay_id);

        if ($phone !== '') {
            $p = Patient::query()->findOrFail($stay->patient_id);
            $person = Account::forPhone(Phone::from($phone))->people()->firstOrCreate(['relation' => 'self'], ['first_name' => $p->first_name, 'last_name' => $p->last_name, 'birth_date' => $p->birth_date]);
            CareLink::create(['person_id' => $person->id, 'for_centre_id' => $centre->id, 'patient_id' => $p->id, 'checked_at' => now(), 'sees_all' => true]);
        }

        $stay->update(['state' => 'gone', 'way' => 'home', 'in_at' => now()->subDays(9), 'ended_at' => now()->subDays(3), 'ended_by' => $nurse->id, 'ready_at' => $stay->ready_at ?? now()->subDays(3), 'ready_by' => $stay->ready_by ?? $doctor->id]);
        BedTime::query()->where('stay_id', $stay->id)->update(['from_at' => $stay->ended_at, 'until_at' => $stay->ended_at, 'freed_by' => $nurse->id]);
        $this->line($stay, 'asked', [], 'Black and White Medicals', null, 60);
        $this->thing($stay, 'Example: walking frame', 'Made-up lending shop', '011 555 0170', $country->today()->subDay()->toDateString(), $country->today()->addDays(40)->toDateString(), 'asked', $writer);
        $this->thing($stay, 'Example: chair for the shower', 'The family', '', null, null, 'shown', $writer);
        $report = $this->report($stay, $doctor, $centre);
        $this->door($report, 'Dr Example Naidoo', 'asked', $nurse);
        $gone = Stay::query()->with('patient')->where('state', 'gone')->whereNotIn('way', ['died', 'mistake'])->whereKeyNot($stay->id)->where('ended_at', '>', now()->subDays(20))->where('ended_at', '<', now()->subDays(2))->orderByDesc('ended_at')->orderBy('id')->get();
        $answers = fn (string $worse): array => [['words' => 'Example: do you feel worse than on the day you went home?', 'answer' => $worse, 'look' => $worse !== 'no'], ['words' => 'Example: do you have all your medicines?', 'answer' => 'yes', 'look' => false], ['words' => 'Example: does somebody help you at home?', 'answer' => 'yes', 'look' => false]];

        foreach ($gone as $i => $s) {
            $first = $s->patient->first_name;

            if ($i === 0) {
                $this->line($s, 'said', ['answers' => $answers('yes'), 'words' => 'I am hot since last night', 'look' => true], $s->patient->name(), null, 25);
                $this->thing($s, 'Example: things for the wound', 'Made-up pharmacy', '011 555 0171', $country->today()->toDateString(), null, 'wanted', $writer);
            } elseif ($i === 1) {
                $this->line($s, 'missed', ['words' => 'It rang, nobody was there'], $nurse->name, $nurse, 200);
                $other = $this->report($s, $doctor, $centre);
                $open = $this->door($other, 'Dr Example Botha', 'open', $nurse);
                $open->update(['read_at' => now()->subHours(3)]);
                NextLook::create(['door_id' => $open->id, 'key' => (string) str()->uuid(), 'what' => 'asked', 'words' => ['words' => 'Example: until when does the medicine go on?'], 'by' => 'Dr Example Botha']);
            } elseif ($i !== 2) {
                $i % 6 === 5 ? $this->line($s, 'stop', ['words' => 'Made-up example: called three times, not reached'], $nurse->name, $nurse, 600) : $this->line($s, 'called', ['answers' => $answers('no'), 'who' => $first, 'words' => '', 'agreed' => 'Made-up example: calls if something changes', 'look' => false], $nurse->name, $nurse, 700);
            }
        }
    }

    private function report(Stay $stay, StaffMember $doctor, Centre $centre): NextReport
    {
        $this->next->write($stay->id, ['parts' => ['for' => 'Made-up example: an infection of the lung, on the right.', 'done' => "Made-up example: medicine into a vein for four days, then tablets.\nPicture of the chest on the first and the fourth day.", 'now' => 'Made-up example: walks alone, breathes calmly, eats well.', 'changed' => 'Made-up example: one tablet is new, one was stopped because both do not go together.', 'open' => 'Made-up example: one test of the blood is still at the laboratory. We call you.'], 'asks' => [['words' => 'Example: listen to the lung', 'day' => Country::of($centre->country)->today()->addDays(6)->toDateString()], ['words' => 'Example: look at the medicines with the patient', 'day' => null]], 'contact' => ['name' => 'Ward A, day and night', 'phone' => '011 555 0142']], (string) str()->uuid(), $doctor);
        $report = NextReport::query()->where('stay_id', $stay->id)->whereNull('signed_at')->whereNull('off_at')->sole();
        $this->next->sign($report->id, $centre, $doctor);

        return $report->refresh();
    }

    private function door(NextReport $report, string $name, string $state, StaffMember $by): NextDoor
    {
        return NextDoor::create(['report_id' => $report->id, 'key' => (string) str()->uuid(), 'who' => ['name' => $name, 'practice' => 'Made-up practice', 'phone' => '011 555 0180'], 'state' => $state, 'made_by' => $by->id,
            ...($state === 'open' ? ['answer' => ['by' => 'The patient', 'how' => 'here'], 'answered_at' => now()->subDay(), 'code_print' => NextDesk::codePrint(bin2hex(random_bytes(8))), 'opened_at' => now()->subDay(), 'until' => now()->addDays(20)] : [])]);
    }

    private function thing(Stay $stay, string $name, string $from, string $phone, ?string $needed, ?string $back, string $state, StaffMember $by): void
    {
        $thing = $this->line($stay, 'thing', ['name' => $name, 'from' => $from, 'phone' => $phone, 'needed' => $needed, 'back' => $back], $by->name, $by, 4000);
        $state === 'wanted' || $this->line($stay, 'step', ['of' => $thing->id, 'state' => $state, 'words' => ''], $by->name, $by, 3000);
    }

    /** @param  array<string, mixed>  $body */
    private function line(Stay $stay, string $kind, array $body, string $by, ?StaffMember $staff, int $ago): AfterLine
    {
        $line = new AfterLine(['stay_id' => $stay->id, 'key' => (string) str()->uuid(), 'kind' => $kind, 'body' => $body, 'by' => $by, 'staff_id' => $staff?->id]);
        $line->created_at = now()->subMinutes($ago);
        $line->save();

        return $line;
    }
}
