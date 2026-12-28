<?php

declare(strict_types=1);

namespace App\Demo;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Country\Country;
use App\Identity\Phone;
use App\Patients\Patient;
use App\PhoneDesk\PhoneBook;
use App\PhoneDesk\PhoneCall;
use App\PhoneDesk\PhoneTry;
use App\Safety\PaperDesk;
use App\Staff\LeaveDesk;
use App\Staff\StaffLeave;
use App\Staff\Training;
use App\Staff\TrainingDesk;
use App\Updates\Update;
use App\Updates\Updates;
use Illuminate\Support\Facades\DB;

/** Made-up days off, trainings and calls. */
final readonly class DemoWork
{
    public function __construct(private Updates $updates, private Team $team, private LeaveDesk $leave, private TrainingDesk $training, private PaperDesk $papers) {}

    /** @param  string  $agent  Phone of a call-centre agent. Empty: somebody made up */
    public function fill(Centre $centre, StaffMember $owner, Country $country, string $agent): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");

        foreach ([LeaveDesk::UPDATE, PhoneBook::UPDATE] as $key) {
            $row = Update::query()->firstOrNew(['key' => $key], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
            $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        }

        $this->updates->forget();
        $this->team->invite(($agent === '' ? Phone::madeUp() : Phone::from($agent)), 'Kabelo Molefe', ['call-centre-agent'], $owner);
        StaffMember::query()->where('status', 'invited')->update(['status' => 'active']);
        $all = StaffMember::query()->get()->keyBy(fn (StaffMember $m): string => $m->name);
        $this->people($centre, $owner, $country, $all->all());
        $this->calls($owner, $all['Kabelo Molefe'], $all['Thandi Radebe'], $country);
    }

    /** @param  array<array-key, StaffMember>  $all */
    private function people(Centre $centre, StaffMember $owner, Country $country, array $all): void
    {
        $today = $country->today();
        $day = fn (int $n): string => $today->copy()->addDays($n)->toDateString();
        $id = fn (): string => (string) str()->uuid();
        [$pieter, $thandi, $busi, $kabelo] = [$all['Dr Pieter van Wyk'], $all['Thandi Radebe'], $all['Busisiwe Nkosi'], $all['Kabelo Molefe']];

        foreach ([[$owner, -2200], [$pieter, -1100], [$thandi, -800], [$busi, -420], [$kabelo, -60]] as [$who, $ago]) {
            $this->training->dates($who, ['started' => $day($ago), 'last' => null, 'week' => 5, 'yearly' => 15], $country, $owner);
        }

        foreach ([[$pieter, 'yearly', 0, 4], [$pieter, 'yearly', 45, 52], [$thandi, 'study', 17, 18], [$kabelo, 'family', 31, 32]] as [$who, $kind, $from, $to]) {
            $this->leave->write($who, $kind, $day($from), $day($to), '', $id(), $centre, $owner);
        }

        foreach ([[$thandi, 'yearly', -90, -84, 5], [$busi, 'sick', -40, -39, 2], [$thandi, 'sick', -150, -150, 1]] as [$who, $kind, $from, $to, $days]) {
            StaffLeave::create(['staff_member_id' => $who->id, 'kind' => $kind, 'first_day' => $day($from), 'last_day' => $day($to), 'days' => $days, 'state' => 'yes', 'asked_by' => $who->id, 'answered_by' => $owner->id, 'key' => $id()]);
        }

        $this->leave->write($busi, 'yearly', $day(23), $day(30), 'My sister gets married', $id(), $centre, $busi);
        $this->training->starter($owner);
        $list = Training::query()->get()->keyBy('title');

        foreach ([['First day at work', [$owner, $pieter, $thandi, $busi, $kabelo], -50, 'Checklist signed'], ['Fire and the way out', [$owner, $pieter, $thandi, $busi], -345, 'Drill with the fire brigade'], ['Life support', [$owner, $pieter, $thandi], -300, 'Red Cross, certificate 4471'], ['Clean hands and infection', [$thandi, $busi], -120, 'Sister Radebe'], ['Privacy of patients', [$owner, $busi, $kabelo], -45, 'Online course, certificate 88'], ['Working with this system', [$owner, $thandi, $busi], -30, 'Shown by HQ']] as [$title, $people, $ago, $proof]) {
            $this->training->learned($list[$title], array_map(fn (StaffMember $m): string => $m->id, $people), $day($ago), $proof, $country, $owner);
        }

        foreach ([[$owner, 'hpcsa', 'MP 0412345', 210], [$pieter, 'hpcsa', 'MP 0567890', 210], [$thandi, 'sanc', '14455667', 24], [$pieter, 'cover', 'PI 88123', 130]] as [$who, $kind, $number, $in]) {
            $this->papers->add($who, $kind, null, $number, $day($in), $owner);
        }
    }

    private function calls(StaffMember $owner, StaffMember $agent, StaffMember $nurse, Country $country): void
    {
        $today = $country->today();
        $id = fn (): string => (string) str()->uuid();
        $lerato = Patient::query()->get()->firstOrFail(fn (Patient $p): bool => $p->first_name === 'Lerato');
        $make = fn (string $way, ?string $name, string $phone, string $about, ?int $in, array $more = []): PhoneCall => PhoneCall::create(['way' => $way, 'name' => $name, 'phone' => $phone, 'about' => $about, 'next_on' => $in === null ? null : $today->copy()->addDays($in)->toDateString(), 'made_by' => $way === 'missed' ? null : $agent->id, 'key' => $id(), ...$more]);
        $said = fn (PhoneCall $c, string $what, ?StaffMember $by, ?string $note = null): PhoneTry => PhoneTry::create(['call_id' => $c->id, 'what' => $what, 'note' => $note, 'made_by' => $by?->id]);

        $said($make('missed', null, Phone::demo('0301'), 'other', 0), 'missed', null);
        $said($make('missed', null, Phone::demo('0302'), 'other', 0), 'missed', null);
        $c = $make('in', 'Nomvula Zungu', Phone::demo('0303'), 'bill', -1, ['tries' => 1, 'words' => 'Asks why the bill came twice', 'part' => 'morning']);
        $said($c, 'began', $agent);
        $said($c, 'no', $agent);
        $c = $make('in', 'Lerato Khumalo', (string) $lerato->phone, 'care', 0, ['patient_id' => $lerato->id, 'owner_id' => $nurse->id]);
        $said($c, 'began', $agent);
        $said($c, 'care', $agent, $nurse->name);
        $said($make('in', 'Peter Adams', Phone::demo('0304'), 'paper', 2, ['words' => 'Letter for his employer']), 'began', $agent);

        // Calls of the last two weeks, always the same ones.
        $names = ['Anele Dlamini', 'Maria Botha', 'James Peters', 'Zodwa Khoza', 'Yusuf Khan', 'Grace Mahlangu'];
        $kinds = ['book', 'change', 'book', 'question', 'bill', 'book', 'change'];
        $ends = ['book' => 'booked', 'change' => 'moved', 'question' => 'helped', 'bill' => 'helped'];

        for ($ago = 13; $ago >= 0; $ago--) {
            $on = $today->copy()->subDays($ago)->setTime(0, 5);

            for ($i = 0; $i < ($ago === 0 ? 3 : 5 + ($ago * 5) % 7); $i++) {
                $about = $kinds[($ago + $i) % 7];
                $missed = $i % 4 === 3;
                $call = $make($missed ? 'missed' : 'in', $names[($ago * 2 + $i) % 6], Phone::demo('04'.str_pad((string) ($ago * 7 + $i), 2, '0', STR_PAD_LEFT)), $about, $missed || $i === 1 ? -$ago : null, ['state' => 'done', 'ended' => $ends[$about], 'ended_at' => $on]);
                $call->forceFill(['created_at' => $on, 'ended_at' => $on])->saveQuietly();
            }
        }
    }
}
