<?php

declare(strict_types=1);

namespace App\Demo;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Country\Country;
use App\Identity\Phone;
use App\Patients\Patient;
use App\Updates\Update;
use App\Updates\Updates;
use App\WardEase\NextPerson;
use App\Wards\ScoreDesk;
use App\Wards\ShiftDesk;
use App\Wards\Stay;
use App\Wards\WardOrder;
use App\Wards\WardTask;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** A shift of a ward nurse. One person gets worse. Every number is invented, also those of the score. After DemoWardRound. */
final readonly class DemoWardNurse
{
    public function __construct(private Updates $updates, private Team $team, private ShiftDesk $desk, private ScoreDesk $scores) {}

    /** @param  string  $phone  Of a ward nurse. Empty: made up */
    public function fill(Centre $centre, StaffMember $owner, Country $country, string $phone): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");

        foreach ([ShiftDesk::UPDATE, NextPerson::UPDATE] as $key) {
            $row = Update::query()->firstOrNew(['key' => $key], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
            $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        }

        $this->updates->forget();
        $nurse = $this->team->invite($phone === '' ? Phone::madeUp() : Phone::from($phone), 'Sister Zanele Mokoena', ['ward-nurse'], $owner);
        $nurse->update(['status' => 'active']);
        $all = StaffMember::query()->where('status', 'active')->orderBy('id')->get();
        $grace = $all->firstWhere('name', 'Sister Grace Moloi') ?? $owner;
        $doctor = $all->firstWhere('name', 'Dr Lindiwe Khumalo') ?? $owner;
        $zulu = $all->firstWhere('name', 'Dr Themba Zulu') ?? $owner;
        $band = fn (string $to, string $points): array => ['to' => $to, 'points' => $points];
        $step = fn (int $from, ?int $one, int $again, string $call, string $words): array => ['from' => $from, 'one' => $one, 'again' => $again, 'call' => $call, 'words' => $words];
        $parts = [
            'systolic' => [$band('77', '4'), $band('99', '2'), $band('199', '0'), $band('', '3')], 'pulse' => [$band('33', '4'), $band('99', '0'), $band('122', '2'), $band('', '4')],
            'breaths' => [$band('7', '4'), $band('22', '0'), $band('', '3')], 'temperature' => [$band('34,4', '3'), $band('38,8', '0'), $band('', '2')], 'oxygen' => [$band('88', '4'), $band('93', '2'), $band('', '0')],
            'awake' => ['alert' => '0', 'confused' => '4', 'voice' => '4', 'pain' => '4', 'none' => '4'],
        ];
        $steps = [$step(0, null, 480, '', 'Go on as planned'), $step(2, null, 240, 'today', 'Tell the nurse who leads the shift'), $step(6, 4, 60, 'soon', 'Call the doctor of the ward')];
        $rule = $this->scores->save(['replaces' => null, 'name' => 'Made-up example, never for real patients', 'source' => 'Invented for this demonstration', 'from' => 0, 'to' => null, 'pregnant' => false, 'parts' => $parts, 'steps' => $steps], $zulu);
        $this->scores->sign($rule->id, 'Clinical lead, made up', $doctor);
        $this->scores->save(['replaces' => $rule->id, 'name' => 'Made-up example, never for real patients', 'source' => 'Invented for this demonstration, second version', 'from' => 0, 'to' => null, 'pregnant' => false, 'parts' => $parts, 'steps' => [...$steps, $step(9, null, 15, 'now', 'Stay with the patient, and call at once')]], $zulu);

        $stays = Stay::query()->where('state', 'in')->orderBy('in_at')->orderBy('id')->limit(7)->get()->all();

        if (count($stays) < 6) {
            return;
        }

        $key = fn (): string => (string) str()->uuid();
        $calm = ['systolic' => 124, 'diastolic' => 78, 'pulse' => 74, 'breaths' => 16, 'temperature' => 36.8, 'oxygen' => 97, 'awake' => 'alert', 'air' => 'room'];
        $worse = [[], ['pulse' => 88, 'temperature' => 37.9], ['pulse' => 97, 'breaths' => 20, 'temperature' => 38.4, 'oxygen' => 95], ['systolic' => 104, 'diastolic' => 66, 'pulse' => 112, 'breaths' => 22, 'temperature' => 38.7, 'oxygen' => 94], ['systolic' => 94, 'diastolic' => 58, 'pulse' => 124, 'breaths' => 26, 'temperature' => 39.1, 'oxygen' => 92]];

        foreach ($stays as $i => $s) {
            $patient = Patient::query()->withoutGlobalScope('real')->findOrFail($s->patient_id);
            $age = (int) Carbon::parse($patient->birth_date)->age;
            $no = $patient->sex === 'female' && $age >= 10 && $age <= 60 ? ['pregnant' => 'no'] : [];
            // The last one was not measured at all. The page has to say so.
            $i === 6 || $this->desk->plan($s->id, ['kind' => 'measure', 'words' => 'Measure', 'at' => now()->addMinutes(10), 'every' => 480, 'key' => $key()], $i === 0 ? $doctor : $grace);

            foreach ($i === 6 ? [] : $worse as $n => $change) {
                $at = $i === 5 ? now()->subMinutes([1450, 970, 490, 250, 9][$n]) : now()->subMinutes(1980 - $n * 480 + $i * 7);

                if ($s->in_at !== null && $at->lt($s->in_at)) {
                    continue;
                }

                $turn = ['systolic' => 118 + ($i * 7 + $n * 5) % 19, 'diastolic' => 70 + ($i * 3 + $n * 4) % 13, 'pulse' => 66 + ($i * 5 + $n * 3) % 17, 'breaths' => 14 + ($i + $n) % 5, 'temperature' => round(36.4 + (($i + $n * 2) % 7) / 10, 1), 'oxygen' => 95 + ($i + $n) % 4];
                $this->desk->measure($s->id, [...$calm, ...($i === 5 ? $change : $turn), ...$no], $i === 5 && $n === 4 ? 'Made-up example: shivers, and says she feels bad' : '', $at->startOfMinute(), $key(), $centre, $n % 2 === 0 ? $grace : $nurse);
                // The task was ended at the hour of the measurement, not when this example was made.
                WardTask::query()->where('stay_id', $s->id)->where('kind', 'measure')->where('done_at', '>', now()->subMinute())->update(['due_at' => $at->copy()->subMinutes(5), 'done_at' => $at]);
            }
        }

        $task = fn (int $i, string $words, ?int $minutes, ?int $every = null, ?StaffMember $by = null): WardTask => $this->desk->plan($stays[$i]->id, ['kind' => 'task', 'words' => $words, 'at' => $minutes === null ? null : now()->addMinutes($minutes)->startOfMinute(), 'every' => $every, 'key' => $key()], $by ?? $grace);
        $late = $task(0, 'Turn to the other side', 5, 120);
        $task(1, 'Walk to the window and back', 20);
        $task(3, 'Change the bandage', 45, null, $doctor);
        $moved = $task(1, 'Help with washing', 15);
        $task(4, 'Bring to the X-ray', 150);
        $task(2, 'Help with lunch', 180, 1440);
        $task(5, 'Offer something to drink', 60, 120);
        $task(4, 'Ask what she likes to eat', null);
        WardTask::query()->whereKey($late->id)->update(['due_at' => now()->subMinutes(55)->startOfMinute()]);
        $this->desk->later($stays[1]->id, $moved->id, 'Made-up example: visitors are here', now()->addMinutes(75)->startOfMinute(), $key(), $nurse);

        // What was done in this shift, some of it late.
        foreach (range(1, 22) as $n) {
            $s = $stays[$n % 6];
            $at = now()->subMinutes($n * 31)->startOfMinute();
            $order = WardOrder::create(['stay_id' => $s->id, 'patient_id' => $s->patient_id, 'made_by' => $grace->id, 'key' => $key()]);
            WardTask::create(['stay_id' => $s->id, 'patient_id' => $s->patient_id, 'order_id' => $order->id, 'words' => ['Turn to the other side', 'Help with washing', 'Offer something to drink', 'Make the bed'][$n % 4], 'due' => 'today', 'due_at' => $n % 5 === 0 ? null : $at->copy()->subMinutes($n % 4 === 1 ? 50 : 10), 'place' => 1, 'done_at' => $at, 'done_by' => $n % 2 === 0 ? $grace->id : $nurse->id]);
        }

        foreach ([0, 1, 5] as $i) {
            $this->desk->care($stays[$i]->id, 'take', null, null, $key(), $centre, $nurse);
        }

        $this->desk->care($stays[2]->id, 'take', null, null, $key(), $centre, $grace);
        $this->desk->care($stays[3]->id, 'take', null, null, $key(), $centre, $grace);
        $this->desk->care($stays[3]->id, 'give', $nurse->id, 'Made-up example: the bandage was wet this morning. The doctor comes.', $key(), $centre, $grace);
    }
}
