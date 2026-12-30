<?php

declare(strict_types=1);

namespace App\Demo;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Country\Country;
use App\Identity\Phone;
use App\Updates\Update;
use App\Updates\Updates;
use App\WardLead\LeadDesk;
use App\WardLead\LeadLine;
use App\WardLead\LeadRule;
use App\WardLead\StayMark;
use App\Wards\DutyDesk;
use App\Wards\Stay;
use App\Wards\Ward;
use App\Wards\WardDuty;
use App\Wards\WardShift;
use Illuminate\Support\Facades\DB;

/** The ward at one look. After DemoWardNurse. Every level, number and risk is invented, and no nurse has read them. */
final readonly class DemoWardLead
{
    public function __construct(private Updates $updates, private Team $team, private LeadDesk $desk, private DutyDesk $duties) {}

    /** @param  string  $phone  Of the ward manager. Empty: made up */
    public function fill(Centre $centre, StaffMember $owner, Country $country, string $phone): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");
        $row = Update::query()->firstOrNew(['key' => LeadDesk::UPDATE], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        $this->updates->forget();
        $who = function (string $phone, string $name, string $role) use ($owner): StaffMember {
            $m = $this->team->invite($phone === '' ? Phone::madeUp() : Phone::from($phone), $name, [$role], $owner);
            $m->update(['status' => 'active']);

            return $m;
        };
        $manager = $who($phone, 'Sister Nandi Mahlaba', 'ward-manager');
        $second = $who('', 'Lerato Phiri', 'quality-lead');
        [$anna, $busi] = [$who('', 'Anna Fourie', 'ward-nurse'), $who('', 'Busi Ngcobo', 'ward-nurse')];
        $who('', 'David Naidoo', 'ward-nurse');
        $key = fn (): string => (string) str()->uuid();
        $shifts = WardShift::query()->where('active', true)->orderBy('starts')->orderBy('id')->get();
        $per = fn (int $day, int $night): array => $shifts->values()->mapWithKeys(fn (WardShift $s, int $i): array => [$s->id => $i === 0 ? $day : $night])->all();
        $level = fn (string $key, string $name, string $words, int $day, int $night): array => ['key' => $key, 'name' => $name, 'words' => "Made-up example: {$words}", 'per' => $per($day, $night)];
        $this->desk->write('care', null, ['levels' => [$level('l1', 'A little', 'washes and eats alone', 6, 10), $level('l2', 'Much', 'needs help to get up', 3, 5), $level('l3', 'Somebody close by', 'must not be alone for long', 1, 2)], 'roles' => ['ward-nurse', 'nurse', 'midwife'], 'again' => 24], $manager);
        $this->desk->sign(LeadRule::query()->where('kind', 'care')->whereNull('signed_at')->sole()->id, $second);
        $risks = [];

        foreach (['Falls' => ['The bell lies in the hand', 'The bed is low'], 'Sore skin' => ['Look at the heels and the back', 'Help to turn'], 'Own room' => ['Gloves at the door', 'Ask before a visitor goes in']] as $name => $todo) {
            $this->desk->write('risk', null, ['name' => $name, 'todo' => array_map(fn (string $t): string => "Made-up example: {$t}", $todo), 'again' => $name === 'Own room' ? null : 12], $manager);
            $this->desk->sign($risks[$name] = LeadRule::query()->where('kind', 'risk')->whereNull('signed_at')->sole()->id, $second);
        }

        $this->desk->write('risk', null, ['name' => 'May get lost', 'todo' => ['Made-up example: somebody walks along'], 'again' => 8], $manager);
        $care = LeadRule::care();
        $stays = Stay::query()->where('state', 'in')->orderBy('in_at')->orderBy('id')->limit(9)->get();
        $mark = function (Stay $s, string $rule, string $kind, ?string $level, ?string $words, int $hours) use ($key, $anna): void {
            $m = new StayMark(['stay_id' => $s->id, 'rule_id' => $rule, 'root_id' => LeadRule::query()->findOrFail($rule)->root_id, 'kind' => $kind, 'level' => $level, 'words' => $words, 'key' => $key(), 'made_by' => $anna->id]);
            $m->created_at = now()->subHours($hours);
            $m->save();
        };

        foreach ($stays as $i => $s) {
            // One nobody has looked at, and one from the day before yesterday.
            $i === 5 || $care === null || $mark($s, $care->id, 'level', ['l1', 'l2', 'l3', 'l2', 'l1', 'l1', 'l2', 'l1', 'l1'][$i], null, $i === 3 ? 40 : 3);
        }

        foreach ([[0, 'Falls', 'She is dizzy when she gets up', 3], [2, 'Falls', 'He forgets to ring', 15], [2, 'Sore skin', 'A red place on the left heel', 4], [4, 'Own room', 'Until somebody of infection control ends it', 20]] as [$i, $name, $words, $hours]) {
            isset($stays[$i]) && $mark($stays[$i], $risks[$name], 'on', null, $words, $hours);
        }

        $ward = Ward::query()->where('name', 'Ward A')->first();
        $duty = $ward === null ? null : WardDuty::query()->where('ward_id', $ward->id)->whereNull('off_at')->where('until_at', '>', now())->orderBy('from_at')->orderBy('created_at')->first();

        if ($ward === null || $duty === null) {
            return;
        }

        // Somebody more in the shift that runs, and one of them did not come.
        $shift = WardShift::query()->findOrFail($duty->shift_id);
        $this->duties->plan($ward->id, $shift->id, $duty->day, $busi->id, false, $country, $manager);
        $line = fn (string $kind, ?string $staff, ?string $words) => LeadLine::create(['ward_id' => $ward->id, 'shift_id' => $shift->id, 'day' => $duty->day, 'kind' => $kind, 'staff_id' => $staff, 'words' => $words, 'key' => $key(), 'made_by' => $manager->id]);
        $line('absent', $busi->id, null);
        $line('asked', $anna->id, null);
        $line('note', null, 'Made-up example: Ward B helps with lunch until somebody comes.');
    }
}
