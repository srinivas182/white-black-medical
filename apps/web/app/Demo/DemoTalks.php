<?php

declare(strict_types=1);

namespace App\Demo;

use App\Booking\VisitForm;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Diary\Visit;
use App\Patients\Patient;
use App\Talks\Talk;
use App\Talks\TalkGuest;
use App\Talks\TalkLine;
use App\Updates\Update;
use App\Updates\Updates;
use Illuminate\Support\Facades\DB;

/** Questions between invented doctors: one to the owner, one that was answered, and some that are finished. */
final readonly class DemoTalks
{
    public function __construct(private Updates $updates) {}

    public function fill(StaffMember $owner, Centre $centre): void
    {
        $this->turnOn($centre);
        $people = StaffMember::query()->get();
        $second = $people->firstOrFail(fn (StaffMember $m): bool => $m->roles === ['doctor-and-solo-gp']);
        $nurse = $people->firstOrFail(fn (StaffMember $m): bool => in_array('nurse', $m->roles, true));
        StaffMember::query()->whereKey([$second->id, $nurse->id])->update(['status' => 'active']);
        $patients = Patient::query()->orderBy('file_number')->get()->all();
        VisitForm::query()->firstOrCreate(['visit_id' => Visit::query()->where('patient_id', $patients[0]->id)->oldest('starts_at')->firstOrFail()->id], ['health' => ['medicines' => 'Metformin 850 mg, twice a day', 'allergies' => 'Penicillin: rash', 'more' => '']]);

        $this->talk($patients[3], $nurse, 'team', 'The wound on the foot smells since this morning, but there is no fever. Can you look at it before she goes?', 1, [[$owner, 'asked']], []);
        $this->talk($patients[2], $owner, 'team', 'Dizzy when he stands up, since the new tablets. Would you lower the dose or change the medicine?', 5, [[$second, 'advised']], [[$second, 'words', 'What is the pressure lying and standing?', 1], [$owner, 'words', '142 over 84 lying, 112 over 70 standing.', 2], [$second, 'advice', 'I would lower the dose first and measure again in one week, lying and standing. If he falls or faints, stop it and send him in.', 3]]);

        foreach ([['yes', 3], ['yes', 8], ['part', 14], ['yes', 5], ['other', 30], ['yes', 11]] as $i => [$end, $hours]) {
            $talk = $this->talk($patients[$i % 6], $i % 3 === 0 ? $second : $owner, $i === 4 ? 'nameless' : 'team', ['Which dressing would you use for this wound?', 'Is this rash from the tablets?', 'When would you send this knee to a surgeon?', 'Would you treat this cough now or wait?', 'Red spot on the arm for three weeks, grows slowly. What would you do first?', 'How often should she measure at home?'][$i], 24 * (4 + $i * 9), [], [], $i === 4 ? 'Dr Zola Khoza' : null, $i % 3 === 0 ? $owner : $second, $hours);
            $talk->update(['ended' => $end, 'end_words' => $end === 'yes' ? null : 'I wait for the result of the blood test first.', 'ended_by' => $talk->asked_by, 'ended_at' => $talk->created_at->copy()->addHours($hours + 1)]);
        }
    }

    /**
     * @param  list<array{0: StaffMember, 1: string}>  $guests
     * @param  list<array{0: StaffMember, 1: string, 2: string, 3: int}>  $lines
     */
    private function talk(Patient $patient, StaffMember $by, string $kind, string $question, int $hoursAgo, array $guests, array $lines, ?string $outside = null, ?StaffMember $advisor = null, int $took = 1): Talk
    {
        $at = now()->subHours($hoursAgo);
        $talk = Talk::create(['patient_id' => $patient->id, 'asked_by' => $by->id, 'kind' => $kind, 'urgent' => false, 'question' => $question, 'shown' => ['age' => '51 years', 'sex' => $patient->sex], 'key' => (string) str()->uuid()]);
        $talk->forceFill(['created_at' => $at])->saveQuietly();

        foreach ($guests as [$who, $state]) {
            TalkGuest::create(['talk_id' => $talk->id, 'staff_member_id' => $who->id, 'state' => $state]);
        }

        if ($advisor !== null) {
            $guest = TalkGuest::create(['talk_id' => $talk->id, 'state' => 'advised', ...($outside === null ? ['staff_member_id' => $advisor->id] : ['details' => ['name' => $outside, 'field' => 'Skin', 'number' => 'MP0123456', 'phone' => '0830000000', 'known' => 'register'], 'opened_at' => $at])]);
            $this->line($talk, $outside === null ? $advisor : null, $guest, 'advice', 'Go on as you planned, and look at it again after one week.', $took * 60);
        }

        foreach ($lines as [$who, $kindOf, $words, $after]) {
            $this->line($talk, $who, null, $kindOf, $words, $after * 60);
        }

        return $talk;
    }

    private function line(Talk $talk, ?StaffMember $who, ?TalkGuest $guest, string $kind, string $words, int $minutes): void
    {
        $line = new TalkLine(['talk_id' => $talk->id, 'staff_member_id' => $who?->id, 'talk_guest_id' => $who === null ? $guest?->id : null, 'kind' => $kind, 'words' => $words, 'key' => (string) str()->uuid()]);
        $line->forceFill(['created_at' => $talk->created_at->copy()->addMinutes($minutes)])->save();
    }

    private function turnOn(Centre $centre): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");

        foreach (['talks', 'interpreter'] as $key) {
            $row = Update::query()->firstOrNew(['key' => $key], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
            $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        }

        $this->updates->forget();
    }
}
