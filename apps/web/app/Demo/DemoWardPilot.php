<?php

declare(strict_types=1);

namespace App\Demo;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Updates\Update;
use App\Updates\Updates;
use App\WardPilot\PilotAnswer;
use App\WardPilot\PilotChart;
use App\WardPilot\PilotDesk;
use App\WardPilot\PilotSign;
use App\WardPilot\PilotState;
use App\WardPilot\PilotTalk;
use App\WardPilot\PilotTick;
use App\WardPilot\WardPilot;
use App\Wards\Bed;
use App\Wards\BedTime;
use App\Wards\Ward;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Two wards beside "OldCare", which never existed: one in the middle, one at the end. Every number and every sentence is made up. After DemoWards. */
final readonly class DemoWardPilot
{
    public function __construct(private Updates $updates, private PilotState $state) {}

    public function fill(Centre $centre, StaffMember $owner, Country $country): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");
        $row = Update::query()->firstOrNew(['key' => PilotDesk::UPDATE], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        $this->updates->forget();
        $grace = StaffMember::query()->where('status', 'active')->get()->firstWhere('name', 'Sister Grace Moloi');

        if ($grace === null) {
            return;
        }

        foreach ([['Ward B', 14, 10, 4], ['Ward A', 8, 25, 9]] as [$name, $ago, $least, $days]) {
            $ward = Ward::query()->where('name', $name)->first();
            $stays = $ward === null ? collect() : BedTime::query()->whereNull('until_at')->whereIn('bed_id', Bed::query()->where('ward_id', $ward->id)->select('id'))->orderBy('id')->get(['stay_id', 'patient_id'])->values();

            if ($ward === null || $stays->isEmpty()) {
                continue;
            }

            $ends = $name === 'Ward B';
            $from = $country->today()->subDays($ago);
            $at = fn (int $day, int $hour, int $minute = 0): Carbon => $from->copy()->addDays($day)->setTime($hour, $minute)->utc();
            $pilot = new WardPilot(['ward_id' => $ward->id, 'system' => 'OldCare (made up)', 'from_on' => $from->toDateString(), 'to_on' => $from->copy()->addDays(13)->toDateString(), 'least' => $least, 'minutes' => 15, 'ready' => [['key' => 'readyone', 'words' => 'Everybody of the ward has practised for an hour'], ['key' => 'readytwo', 'words' => 'Each shift has one person who knows it well'], ['key' => 'readythr', 'words' => 'Two tablets are charged']],
                'words' => 'Made-up example: clinical and nursing lead', 'doctor_id' => $owner->id, 'nurse_id' => $grace->id, 'key' => (string) str()->uuid(), 'made_by' => $owner->id, 'begun_at' => $at(0, 0, 5), 'begun_by' => $owner->id]);
            $pilot->created_at = $at(-3, 9);
            $pilot->save();

            foreach (['readyone', 'readytwo', 'readythr'] as $key) {
                $tick = new PilotTick(['pilot_id' => $pilot->id, 'ready' => $key, 'done' => true, 'made_by' => $grace->id]);
                $tick->created_at = $at(-1, 14);
                $tick->save();
            }

            foreach (range(0, $ago) as $d) {
                // One day was forgotten. Today of the ward in the middle is still to come.
                if ($d === 4 || ($d === $ago && ! $ends)) {
                    continue;
                }

                $talk = new PilotTalk(['pilot_id' => $pilot->id, 'day' => $from->copy()->addDays($d)->toDateString(), 'people' => [$grace->id, $owner->id], 'points' => $this->points($d), 'go' => 'on', 'seconds' => 210 + 17 * $d, 'key' => (string) str()->uuid(), 'made_by' => $grace->id]);
                // The ward at its end has talked today, also when somebody looks at it at night.
                $talk->created_at = $at($d, 6, 45)->min(now());
                $talk->save();
            }

            $n = $ends ? 12 : 13;

            foreach (range(0, $n - 1) as $i) {
                $day = $ends ? $i : intdiv($i * $ago, $n);
                $time = min($at($day, 15, $i * 3), now()->subMinutes(30 + $n - $i));
                $who = $stays[$i % $stays->count()];
                [$ours, $theirs, $why] = $this->sides($i, $at($day, 0), $ends);
                $chart = new PilotChart(['pilot_id' => $pilot->id, 'stay_id' => $who->stay_id, 'patient_id' => $who->patient_id, 'day' => $from->copy()->addDays($day)->toDateString(), 'picked' => $i % 5 === 3, 'theirs' => $theirs, 'ours' => $ours, 'minutes' => 15, 'key' => (string) str()->uuid(), 'made_by' => $grace->id]);
                $chart->created_at = $time;
                $chart->save();

                foreach ($this->state->rows($chart) as $r) {
                    if ($r['state'] === 'same' || $why === null) {
                        continue;
                    }

                    // The one that could have harmed was found by a colleague. The owner leads the doctors, and has not looked yet.
                    $by = $why[1] ? (StaffMember::query()->where('status', 'active')->whereNotIn('id', [$owner->id, $grace->id])->orderBy('id')->first() ?? $owner) : $owner;
                    $answer = new PilotAnswer(['chart_id' => $chart->id, 'line' => $r['line'], 'reason' => $why[0], 'care' => $why[1], 'words' => $why[2], 'key' => (string) str()->uuid(), 'made_by' => $by->id]);
                    $answer->created_at = $time->copy()->addMinutes(20);
                    $answer->save();
                }
            }

            if ($ends) {
                PilotSign::create(['pilot_id' => $pilot->id, 'kind' => 'nurse', 'print' => $this->state->print($pilot), 'charts' => $n, 'words' => 'Made-up example: I read every difference. The nurses know what to do when it fails. From my side the ward may go on.', 'name' => $grace->name, 'made_by' => $grace->id]);
            }
        }
    }

    /** @return list<array{key: string, kind: string, words: string}> */
    private function points(int $day): array
    {
        $all = [
            0 => [['near', 'Made-up example: two people with the same family name lie beside each other'], ['change', 'Made-up example: say the birth date too']], 1 => [['slow', 'Made-up example: writing everything twice takes an hour']], 3 => [['good', 'Made-up example: the next bed is one tap away']],
            6 => [['near', 'Made-up example: a tablet had no power at five in the morning'], ['change', 'Made-up example: the night puts all tablets on the charger']], 7 => [['good', 'Made-up example: the late shift found all allergies at once']],
        ];

        return array_map(fn (array $p): array => ['key' => str()->lower(str()->random(8)), 'kind' => $p[0], 'words' => $p[1]], $all[$day] ?? []);
    }

    /** @return array{list<array{kind: string, words: string, value: string, at: ?int}>, list<array{kind: string, words: string, value: string, at: ?int}>, ?array{string, bool, ?string}} */
    private function sides(int $i, Carbon $day, bool $ends): array
    {
        $item = fn (string $kind, string $value, int $minute, string $words = ''): array => ['kind' => $kind, 'words' => $words, 'value' => $value, 'at' => $day->copy()->addMinutes($minute)->getTimestamp()];
        $all = [$item('pulse', (string) (70 + $i), 485), $item('systolic', (string) (118 + $i), 485), $item('diastolic', (string) (74 + $i % 5), 485), $item('temperature', '36.'.($i % 9), 486), $item('oxygen', (string) (95 + $i % 4), 486), $item('given', 'Given', 545, 'Trialin 5 mg'), $item('pulse', (string) (72 + $i), 965), ['kind' => 'allergy', 'words' => 'Mockicillin (made up)', 'value' => '', 'at' => null]];
        $theirs = $all;
        $why = null;

        switch ($i) {
            case 2:
                $theirs[0]['at'] = (int) $theirs[0]['at'] + 2700;
                $why = ['late', false, null];
                break;
            case 4:
                unset($theirs[4]);
                $why = ['theirs', false, 'Made-up example: forgotten in OldCare, and written there now'];
                break;
            case 7:
                $theirs[5]['words'] = 'Trialin 5 mg tablet';
                $why = ['way', false, 'Made-up example: the same tablet'];
                break;
            case 9:
                $theirs[3]['value'] = '37.8';
                $why = ['fixed', false, 'Made-up example: a typing mistake here, corrected with a reason'];
                break;
            case 11:
                if (! $ends) {
                    array_pop($all);
                    $why = ['missing', true, 'Made-up example: the allergy stood only in OldCare. No medicine of this kind was given'];
                }

                break;
            case 12:
                $theirs[2]['value'] = '94';
                break;
        }

        return [$all, array_values($theirs), $why];
    }
}
