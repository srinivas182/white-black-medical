<?php

declare(strict_types=1);

namespace App\Demo;

use App\BeforeOperation\Operation;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Theatre\TheatreCase;
use App\Theatre\TheatreDesk;
use App\Theatre\TheatreFormDesk;
use App\Theatre\TheatreRules;
use App\Updates\Update;
use App\Updates\Updates;
use App\Wards\Stay;
use App\Wards\StayPlan;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Operations of today and of the last days. After DemoOperations. Every line, word and name is invented, and no doctor has read them. */
final readonly class DemoTheatre
{
    public function __construct(private Updates $updates, private TheatreFormDesk $forms, private TheatreDesk $desk, private TheatreRules $rules) {}

    public function fill(Centre $centre, Country $country): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");
        $row = Update::query()->firstOrNew(['key' => TheatreDesk::UPDATE], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        $this->updates->forget();
        $who = fn (string $name): StaffMember => StaffMember::query()->get()->firstOrFail('name', $name);
        [$surgeon, $sleep, $nurse] = [$who('Dr Palesa Moloi'), $who('Dr Ravi Pillay'), $who('Sister Zodwa Khumalo')];
        $line = fn (string $key, string $words, bool $want = true, bool $na = false): array => ['key' => $key, 'words' => "Example: {$words}", 'want' => $want, 'na' => $na];
        $check = $this->forms->save('check', 'en', ['moments' => [
            'sleep' => [$line('1', 'has the patient said name and birth date?'), $line('2', 'does everybody say the same side?', na: true), $line('3', 'is the machine for sleep looked at?')],
            'cut' => [$line('1', 'has everybody said name and work?'), $line('2', 'does the mark fit the pictures?', na: true), $line('3', 'does somebody expect a problem?', want: false)],
            'leave' => [$line('1', 'were the tools counted aloud?'), $line('2', 'does the ward know what to do?')],
        ]], $sleep);
        $this->forms->sign($check->id, $surgeon);
        $consent = $this->forms->save('consent', 'en', ['words' => "Made-up example, no lawyer has read it.\nA doctor has talked with me. I know what is done, what can go wrong, and what else is possible. I may take back my yes at any time."], $sleep);
        $this->forms->sign($consent->id, $surgeon);
        $key = fn (): string => (string) str()->uuid();
        $sign = [[[60, 150], [90, 60], [120, 150], [150, 70], [180, 150], [220, 90], [260, 150], [300, 80], [340, 150], [400, 120]]];
        $yes = fn (TheatreCase $c): null => $this->desk->yes($c->id, ['version' => 1, 'who' => 'patient', 'name' => '', 'relation' => '', 'why' => '', 'beside' => '', 'lang' => 'en', 'helper' => '', 'way' => 'screen', 'form' => $consent->id, 'lines' => $sign, 'where' => ''], $key(), $surgeon);
        $mark = fn (TheatreCase $c): null => $this->desk->mark($c->id, 1, $c->side, 'Example: an arrow above the place', true, $key(), $surgeon);
        $moment = fn (TheatreCase $c, string $m): bool => $this->desk->check($c->id, $m, 1, $check->id, array_map(fn (array $l): string => $l['want'] ? 'yes' : 'no', array_column($check->lines($m), null, 'key')), [], ['Dr Moloi', 'Dr Pillay', 'Sister Khumalo'], null, $key(), $centre, $nurse);
        $note = fn (TheatreCase $c, bool $sign): null => $this->desk->note($c->id, $c->side, '', [...array_map(fn (array $f): string => $f['must'] ? 'Made-up example.' : '', $this->rules->note), 'team' => 'Dr Moloi, Dr Pillay, Sister Khumalo', 'problems' => 'None', 'left' => 'Nothing'], $sign, $key(), $sign ? $surgeon : $nurse);
        $case = fn (string $from, string $id, string $what, string $side, ?string $at, ?string $urgent = null): TheatreCase => $this->desk->begin($from === 'stay' ? 'stay' : 'operation', $id, ['what' => "Example: {$what}", 'side' => $side, 'urgent' => $urgent, 'at' => $at, 'surgeon' => $surgeon->id, 'key' => $key()], $centre, $surgeon);
        $stays = Stay::query()->where('state', 'in')->orderBy('number')->limit(5)->pluck('id')->all();
        [$before, $now] = [Carbon::getTestNow(), Carbon::now()];

        // The last days, each at its own time.
        foreach ([9, 8, 6, 5, 5, 2, 1] as $i => $ago) {
            Carbon::setTestNow($now->copy()->subDays($ago));
            $c = $case('stay', $stays[$i % count($stays)], 'small operation', 'right', null);
            $yes($c);
            $mark($c);
            $moment($c, 'sleep');
            $i === 2 ? $this->desk->goOn($c->id, 'cut', 'Example: nobody had time', $key(), $nurse) : $moment($c, 'cut');
            $moment($c, 'leave');
            $note($c, true);
        }

        Carbon::setTestNow($before);
        $today = $country->today()->toDateString();
        // Today: one that is finished without a signature, one in the operation, one that waits for a yes, and an emergency.
        $c = $case('stay', $stays[0], 'operation at the hand', 'left', "{$today} 07:30");
        $yes($c);
        $mark($c);
        $moment($c, 'sleep');
        $moment($c, 'cut');
        $moment($c, 'leave');
        $note($c, false);
        $c = $case('stay', $stays[1], 'operation at the hip', 'right', "{$today} 09:00");
        $yes($c);
        $mark($c);
        $moment($c, 'sleep');
        $moment($c, 'cut');
        $case('stay', $stays[2], 'operation at the shoulder', 'left', "{$today} 13:00");
        $c = $case('stay', $stays[3], 'operation at the belly', 'none', null, 'Example: gets worse by the hour');
        $this->desk->without($c->id, 1, 'Example: does not wake up, and nobody of the family can be reached', 'Dr Ravi Pillay', $key(), $surgeon);

        foreach (Operation::query()->whereNull('off_at')->whereIn('plan_id', StayPlan::query()->where('state', 'planned')->select('id'))->orderBy('at')->get() as $o) {
            $first = StayPlan::query()->with('patient')->findOrFail($o->plan_id)->patient->first_name;

            if ($first === 'Nomvula' || $first === 'Farouk') {
                $c = $case('operation', $o->id, 'small operation at the knee', $first === 'Nomvula' ? 'left' : 'right', null);
                $first === 'Nomvula' && $yes($c);
            }
        }
    }
}
