<?php

declare(strict_types=1);

namespace App\Demo;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\HospitalJobs\HospitalJob;
use App\HospitalJobs\JobDesk;
use App\HospitalJobs\JobKind;
use App\HospitalJobs\JobLine;
use App\HospitalJobs\LeaveDesk;
use App\HospitalJobs\LeaveHold;
use App\HospitalJobs\LeaveReason;
use App\HospitalJobs\LeaveRide;
use App\Identity\Phone;
use App\Updates\Update;
use App\Updates\Updates;
use App\Wards\Stay;
use Illuminate\Support\Facades\DB;

/** Jobs, and who could go home. After DemoHospitalDay. Every job, every minute and every reason is invented. */
final readonly class DemoJobs
{
    public function __construct(private Updates $updates, private Team $team, private JobDesk $desk, private LeaveDesk $leave) {}

    /**
     * @param  string  $porter  Phone. Empty: made up
     * @param  string  $helper  Phone of the discharge coordinator. Empty: made up
     */
    public function fill(Centre $centre, StaffMember $owner, string $porter, string $helper): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");
        $row = Update::query()->firstOrNew(['key' => JobDesk::UPDATE], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        $this->updates->forget();
        $who = function (string $phone, string $name, string $role) use ($owner): StaffMember {
            $m = $this->team->invite($phone === '' ? Phone::madeUp() : Phone::from($phone), $name, [$role], $owner);
            $m->update(['status' => 'active']);

            return $m;
        };
        $jabu = $who($porter, 'Jabu Nkosi', 'porter-cleaning-and-kitchen');
        $other = $who('', 'Maria Jacobs', 'porter-cleaning-and-kitchen');
        $busi = $who($helper, 'Busisiwe Khoza', 'discharge-coordinator');
        $nurse = StaffMember::query()->where('status', 'active')->orderBy('id')->get()->firstWhere('name', 'Sister Grace Moloi') ?? $owner;
        $key = fn (): string => (string) str()->uuid();

        foreach ([['Take a patient', 'carry', true, 'Made-up example: greet, ask for the name, brakes on before somebody gets up.', 20], ['Bring something', 'carry', false, '', 30], ['Bring a sample to the laboratory', 'carry', false, 'Made-up example: in the closed box.', 15], ['Clean a spill', 'clean', false, 'Made-up example: put up the yellow sign first.', 10], ['A late meal', 'kitchen', false, '', 30], ['Something is broken', 'other', false, '', null]] as [$name, $group, $person, $words, $minutes]) {
            $this->desk->kind(null, ['name' => $name, 'group' => $group, 'person' => $person, 'words' => $words, 'minutes' => $minutes, 'active' => true], $owner);
        }

        foreach ([['Waits for medicines', 'Pharmacy'], ['Nobody can fetch this person', 'Discharge coordinator'], ['Something for home is missing', 'Social worker'], ['Waits for a result', 'Ward doctor'], ['The bill is not clear', 'Admissions clerk']] as [$name, $team]) {
            $this->leave->reason(null, $name, $team, true, $owner);
        }

        $kinds = JobKind::query()->pluck('id', 'name')->map(strval(...));
        $reasons = LeaveReason::query()->pluck('id', 'name')->map(strval(...));
        $stays = Stay::query()->where('state', 'in')->orderBy('in_at')->orderBy('id')->limit(7)->get()->all();
        $job = function (string $kind, ?Stay $stay, string $place, string $goal, ?string $needs, bool $first, int $ago, array $lines = [], ?int $in = null) use ($kinds, $key, $nurse): void {
            $j = new HospitalJob(['kind_id' => $kinds[$kind], 'stay_id' => $stay?->id, 'place' => $place, 'goal' => $goal, 'needs' => $needs, 'first' => $first, 'at' => $in === null ? null : now()->addMinutes($in), 'key' => $key(), 'made_by' => $nurse->id]);
            $j->created_at = now()->subMinutes($ago);
            $j->save();

            foreach ($lines as [$step, $by, $minutes, $words]) {
                $l = new JobLine(['job_id' => $j->id, 'kind' => $step, 'words' => $words, 'key' => $key(), 'made_by' => $by->id]);
                $l->created_at = now()->subMinutes($minutes);
                $l->save();
            }
        };

        foreach (range(1, 26) as $n) {
            $ago = $n * 730 + 45;
            $job(['Take a patient', 'Bring something', 'Clean a spill', 'Bring a sample to the laboratory'][$n % 4], null, 'Ward A', $n % 4 === 2 ? '' : 'X-ray', null, false, $ago, [['take', $n % 2 === 0 ? $jabu : $other, $ago - 4, null], ['done', $n % 2 === 0 ? $jabu : $other, $ago - 9 - $n % 13, null]]);
        }

        if (count($stays) < 6) {
            return;
        }

        $job('Take a patient', $stays[1], '', 'X-ray', 'Wheelchair, and a blanket', false, 14);
        $job('Clean a spill', null, 'Corridor in front of Ward A', '', 'Water on the floor', true, 6);
        $job('Bring a sample to the laboratory', null, 'Ward B, desk', 'Laboratory', 'The box stands on the desk', false, 27);
        $job('Take a patient', $stays[2], '', 'Physiotherapy', 'Walks with somebody beside', false, 22, [['take', $other, 10, null], ['begin', $other, 8, null]]);
        $job('Bring something', null, 'Store', 'Ward A', 'Two pillows', false, 35, [['take', $other, 25, null], ['back', $other, 20, 'The store is closed until two']]);
        $job('Take a patient', $stays[3], '', 'Main door', 'Wheelchair, and one bag', false, 3, [], 90);
        // Who may go, since when, what holds them, and how they come home.
        $ready = fn (int $i, int $minutes) => $stays[$i]->update(['ready_by' => $nurse->id, 'ready_at' => now()->subMinutes($minutes)]);
        $hold = function (int $i, string $why, ?string $words, int $ago, ?int $end = null) use ($stays, $reasons, $key, $busi): void {
            $h = new LeaveHold(['stay_id' => $stays[$i]->id, 'reason_id' => $reasons[$why], 'words' => $words, 'key' => $key(), 'made_by' => $busi->id, 'ended_at' => $end === null ? null : now()->subMinutes($end), 'ended_by' => $end === null ? null : $busi->id]);
            $h->created_at = now()->subMinutes($ago);
            $h->save();
        };
        $ready(0, 205);
        $ready(1, 70);
        $ready(3, 40);
        $hold(0, 'Waits for medicines', 'Made-up example: two boxes are missing', 180);
        $hold(0, 'Nobody can fetch this person', 'Made-up example: the daughter works until five', 150);
        $hold(3, 'Waits for a result', null, 300, 60);
        $hold(5, 'Something for home is missing', 'Made-up example: a walking frame', 1500);
        LeaveRide::create(['stay_id' => $stays[3]->id, 'kind' => 'family', 'words' => 'Made-up example: the brother, 082 555 0100', 'at' => now()->addMinutes(100), 'key' => $key(), 'made_by' => $busi->id]);
    }
}
