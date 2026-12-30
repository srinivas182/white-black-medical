<?php

declare(strict_types=1);

namespace App\Demo;

use App\BeforeOperation\Operation;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Theatre\TheatreCase;
use App\Theatre\TheatreLine;
use App\TheatreCount\CountDesk;
use App\TheatreCount\CountLine;
use App\TheatreCount\CountList;
use App\TheatreCount\Sample;
use App\TheatrePlan\PlanDesk;
use App\TheatrePlan\TheatrePlace;
use App\TheatrePlan\TheatreSlot;
use App\TheatreStock\TheatreTime;
use App\Updates\Update;
use App\Updates\Updates;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Counts, samples and a plan. Every thing, moment and minute is invented, and nobody of a hospital has read them. After DemoTheatre. */
final readonly class DemoCount
{
    public function __construct(private Updates $updates, private CountDesk $desk, private PlanDesk $plan) {}

    public function fill(Centre $centre, Country $country): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");

        foreach ([CountDesk::UPDATE, PlanDesk::UPDATE] as $key) {
            $row = Update::query()->firstOrNew(['key' => $key], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
            $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        }

        $this->updates->forget();
        $people = StaffMember::query()->get();
        [$surgeon, $sleep, $nurse] = [$people->firstOrFail('name', 'Dr Palesa Moloi'), $people->firstOrFail('name', 'Dr Ravi Pillay'), $people->firstOrFail('name', 'Sister Zodwa Khumalo')];
        $times = ['Example: before the first cut', 'Example: before the belly is closed', 'Example: before the skin is closed'];
        $this->desk->save(['Example: swabs', 'Example: needles', 'Example: clamps'], array_map(fn (string $t): array => ['words' => $t, 'last' => $t === $times[2]], $times), $nurse);
        $this->desk->sign(CountList::query()->sole()->id, $surgeon);
        $key = fn (): string => (string) str()->uuid();
        [$before, $now] = [Carbon::getTestNow(), Carbon::now()];

        foreach (['Theatre 1' => 20, 'Theatre 2' => 20] as $name => $minutes) {
            $this->plan->place(null, 'room', $name, $minutes, $nurse);
        }

        $this->plan->place(null, 'tool', 'Picture machine on wheels', 10, $nurse);
        $place = fn (string $name): string => TheatrePlace::query()->where('name', $name)->sole()->id;
        [$one, $two, $tool] = [$place('Theatre 1'), $place('Theatre 2'), $place('Picture machine on wheels')];
        $line = fn (TheatreCase $c, string $kind, array $body, bool $both = true): CountLine => CountLine::create(['key' => $key(), 'case_id' => $c->id, 'kind' => $kind, 'body' => [...$body, 'staff' => $nurse->name, 'second' => $both ? $sleep->name : null], 'staff_id' => $nurse->id, 'second_id' => $both ? $sleep->id : null]);
        $found = fn (int $swabs, int $want = 20): array => [['name' => 'Example: swabs', 'found' => $swabs, 'want' => $want], ['name' => 'Example: needles', 'found' => 6, 'want' => 6], ['name' => 'Example: clamps', 'found' => 12, 'want' => 12]];
        $in = [['name' => 'Example: swabs', 'n' => 20], ['name' => 'Example: needles', 'n' => 6], ['name' => 'Example: clamps', 'n' => 12]];
        $codes = 0;

        // The last days: signed already, so they are written without the desk.
        foreach (TheatreCase::query()->whereNotNull('closed_at')->where('created_at', '>=', $now->copy()->subDays(13))->orderBy('created_at')->orderBy('id')->get() as $i => $c) {
            Carbon::setTestNow($c->created_at);
            $line($c, 'in', ['items' => $in]);
            $i === 2 && $line($c, 'count', ['time' => $times[2], 'last' => true, 'found' => $found(19)]);
            $i === 4 ? $line($c, 'without', ['why' => 'Example: it had to go very fast'], false) : $line($c, 'count', ['time' => $times[2], 'last' => true, 'found' => $found(20)]);

            if ($i % 2 === 0) {
                Sample::create(['key' => $key(), 'case_id' => $c->id, 'number' => 1, 'code' => 'EXAMPLE'.str_pad((string) (++$codes), 3, '0', STR_PAD_LEFT), 'what' => 'Example: a small piece of skin', 'side' => $c->side, 'keep' => 'Example: in a pot', 'made_by' => $nurse->id, 'second_id' => $sleep->id, 'gone_by' => $nurse->id, 'gone_at' => now(), 'gone_who' => 'Example: Ben, porter', 'gone_to' => 'Example: laboratory in town', ...($i === 6 ? [] : ['here_by' => $nurse->id, 'here_at' => now(), 'here_number' => "EX-{$i}"])]);
            } else {
                $line($c, 'nosample', [], false);
            }

            $from = $c->created_at->copy()->subMinutes(100);
            $real = ['room' => $from->copy()->addMinutes(5 * ($i % 3)), 'out' => $from->copy()->addMinutes(80 + 12 * ($i % 4))];

            foreach (TheatreTime::query()->where('case_id', $c->id)->exists() ? [] : $real as $m => $at) {
                TheatreTime::create(['key' => $key(), 'case_id' => $c->id, 'moment' => $m, 'at' => $at, 'made_by' => $nurse->id]);
            }

            TheatreSlot::create(['key' => $key(), 'case_id' => $c->id, 'room_id' => $i % 2 === 0 ? $one : $two, 'from_at' => $from, 'till_at' => $from->copy()->addMinutes(90), 'team' => [$sleep->id, $nurse->id], 'tools' => [], 'made_by' => $nurse->id]);
        }

        Carbon::setTestNow($before);
        $open = TheatreCase::query()->whereNull('closed_at')->whereNull('off_at')->orderBy('created_at')->orderBy('id')->get();
        $here = $open->filter(fn (TheatreCase $c): bool => TheatreLine::query()->where(['case_id' => $c->id, 'moment' => 'cut'])->exists() && ! TheatreLine::query()->where(['case_id' => $c->id, 'moment' => 'leave'])->exists())->firstOrFail();
        // In the theatre now. One swab is missing at the first count of the end.
        $this->desk->in($here->id, $in, $sleep->id, $key(), $nurse);
        $this->desk->count($here->id, $times[0], ['Example: swabs' => 20, 'Example: needles' => 6, 'Example: clamps' => 12], $sleep->id, $key(), $nurse);
        $this->desk->in($here->id, [['name' => 'Example: swabs', 'n' => 10]], $sleep->id, $key(), $nurse);
        $this->desk->sample($here->id, ['what' => 'Example: a piece of bone', 'side' => $here->side, 'keep' => 'Example: in a pot, dry', 'over' => ''], $sleep->id, $key(), $nurse);

        // The plan of today. Two of them need the same room, and a person has said why.
        $today = $country->today()->toDateString();
        $put = fn (TheatreCase $c, string $room, string $at, int $minutes, ?string $tool, string $anyway): bool => $this->plan->put($c->id, ['room' => $room, 'from' => $at, 'minutes' => $minutes, 'team' => [$nurse->id], 'tools' => $tool === null ? [] : [$tool], 'anyway' => $anyway], $key(), $centre, $surgeon);
        $home = Operation::query()->pluck('id')->all();

        foreach ($open->reject(fn (TheatreCase $c): bool => in_array($c->operation_id, $home, true))->values() as $i => $c) {
            match (true) {
                $c->urgent !== null => null,
                $c->id === $here->id => $put($c, $one, "{$today} 09:00", 120, $tool, 'Example: planned before'),
                default => $put($c, $i % 2 === 0 ? $two : $one, "{$today} ".($c->at?->copy()->setTimezone($country->timezone)->format('H:i') ?? '15:00'), 75, null, 'Example: the first one is short'),
            };
        }
    }
}
