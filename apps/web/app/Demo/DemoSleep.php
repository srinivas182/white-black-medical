<?php

declare(strict_types=1);

namespace App\Demo;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Sleep\SleepDesk;
use App\Sleep\SleepLine;
use App\Sleep\SleepRule;
use App\Sleep\SleepRuleDesk;
use App\Theatre\TheatreCase;
use App\Updates\Update;
use App\Updates\Updates;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Anaesthesia and recovery. Every question, point and word is invented, and no anaesthetist has read them. After DemoTheatre. */
final readonly class DemoSleep
{
    public function __construct(private Updates $updates, private SleepDesk $desk, private SleepRuleDesk $rules) {}

    public function fill(Centre $centre, Country $country): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");
        $row = Update::query()->firstOrNew(['key' => SleepDesk::UPDATE], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        $this->updates->forget();
        $who = fn (string $name): StaffMember => StaffMember::query()->get()->firstOrFail('name', $name);
        [$surgeon, $sleep, $nurse] = [$who('Dr Palesa Moloi'), $who('Dr Ravi Pillay'), $who('Sister Zodwa Khumalo')];
        $this->rules->save('look', ['questions' => [
            ['key' => 'q1', 'words' => 'Example: were there problems with an anaesthesia before?', 'look' => 'yes'], ['key' => 'q2', 'words' => 'Example: did this person eat or drink today?', 'look' => 'yes'], ['key' => 'q3', 'words' => 'Example: can this person climb stairs?', 'look' => 'no'],
        ]], $sleep);
        $option = fn (string $words, int $points): array => ['words' => $words, 'points' => $points];
        $this->rules->save('wake', ['name' => 'Made-up score', 'source' => 'Invented for this demo. No hospital uses it', 'enough' => 7, 'times' => 1, 'again' => 15, 'parts' => [
            ['key' => 'p1', 'words' => 'Example: awake', 'least' => 2, 'options' => [$option('No', 0), $option('When somebody calls', 2), $option('Yes', 3)]],
            ['key' => 'p2', 'words' => 'Example: breathes', 'least' => 2, 'options' => [$option('Needs help', 0), $option('Alone', 3)]],
            ['key' => 'p3', 'words' => 'Example: pain', 'least' => null, 'options' => [$option('Strong', 0), $option('Some', 1), $option('Little or none', 2)]],
        ]], $sleep);
        SleepRule::query()->get()->each(fn (SleepRule $r) => $this->rules->sign($r->id, $surgeon));
        [$look, $wake] = [SleepRule::query()->where('kind', 'look')->sole()->id, SleepRule::query()->where('kind', 'wake')->sole()->id];
        $key = fn (): string => (string) str()->uuid();
        $at = fn (int $ago): string => now($country->timezone)->subMinutes($ago)->format('Y-m-d H:i');
        $sees = function (TheatreCase $c) use ($look, $key, $sleep): void {
            [$before, $now] = [Carbon::getTestNow(), Carbon::now()];
            Carbon::setTestNow($now->copy()->subHours(3));
            $this->desk->look($c->id, ['version' => $c->version, 'rule' => $look, 'answers' => ['q1' => 'no', 'q2' => 'no', 'q3' => 'no'], 'notes' => ['q3' => 'Example: gets out of breath after one floor'], 'found' => 'Made-up example.', 'plan' => 'Made-up example: sleep, and somebody stays beside', 'told' => 'Made-up example: what happens, and what can go wrong', 'go' => true, 'why' => ''], $key(), $sleep);
            Carbon::setTestNow($before);
        };
        $score = function (TheatreCase $c, array $picked, int $ago) use ($wake, $key, $nurse): void {
            [$before, $now] = [Carbon::getTestNow(), Carbon::now()];
            Carbon::setTestNow($now->copy()->subMinutes($ago));
            $this->desk->score($c->id, $wake, $picked, '', $key(), $nurse);
            Carbon::setTestNow($before);
        };
        $given = fn (TheatreCase $c, string $what, string $amount, int $ago): null => $this->desk->given($c->id, "Example: {$what}", $amount, 'vein', $at($ago), $key(), $centre, $sleep);
        $came = fn (TheatreCase $c, int $ago): null => $this->desk->came($c->id, 'Made-up example: calm, some pain at the hand. Call me when it gets worse.', 'Sister Khumalo', $at($ago), $key(), $centre, $sleep);
        $good = ['p1' => 2, 'p2' => 1, 'p3' => 2];
        [$before, $now] = [Carbon::getTestNow(), Carbon::now()];

        // The last days. One went without the score, and nobody has looked at it yet.
        foreach (TheatreCase::query()->whereNotNull('closed_at')->orderBy('day')->orderBy('id')->get() as $i => $c) {
            Carbon::setTestNow($c->created_at->copy()->addHours(2));
            $sees($c);
            $this->desk->begin($c->id, 'Example: full sleep', $at(100), $key(), $centre, $sleep);
            $this->desk->end($c->id, $at(50 + $i), $key(), $centre, $sleep);
            $came($c, 45 + $i);
            $score($c, $good, 2);
            $i === 4 ? $this->desk->without($c->id, 'close', 'Dr Example', 'Example: the ward with more care was ready, and it was better there', 'Dr Palesa Moloi', $key(), $nurse) : $this->desk->left($c->id, 'ward', 'Sister Example', 'Made-up example: look every half hour.', $key(), $nurse);
            $this->desk->sign($c->id, '', $key(), $sleep);
        }

        Carbon::setTestNow($now);
        $of = fn (string $what): ?TheatreCase => TheatreCase::query()->whereNull('closed_at')->whereNull('off_at')->get()->first(fn (TheatreCase $c): bool => str_contains($c->what, $what));

        if (($c = $of('at the hand')) !== null) {
            $sees($c);
            $this->desk->begin($c->id, 'Example: full sleep', $at(110), $key(), $centre, $sleep);
            $given($c, 'medicine A', '1 unit', 109);
            $this->desk->end($c->id, $at(45), $key(), $centre, $sleep);
            $came($c, 40);
            $score($c, ['p1' => 1, 'p2' => 0, 'p3' => 1], 35);
            $score($c, ['p1' => 1, 'p2' => 1, 'p3' => 1], 20);
        }

        if (($c = $of('at the hip')) !== null) {
            $sees($c);
            $this->desk->begin($c->id, 'Example: near the spine', $at(50), $key(), $centre, $sleep);
            $given($c, 'medicine A', '1 unit', 49);
            $given($c, 'medicine B', '2 units', 30);
            $this->desk->note($c->id, 'Example: turned to the left side', $at(40), $key(), $centre, $sleep);
            $wrong = SleepLine::query()->where(['case_id' => $c->id, 'kind' => 'given'])->orderByDesc('id')->firstOrFail();
            $this->desk->undo($c->id, $wrong->id, 'Example: typed twice', $key(), $sleep);
        }

        ($c = $of('at the belly')) === null || $this->desk->unseen($c->id, 'Example: gets worse by the hour', $key(), $sleep);
        Carbon::setTestNow($before);
    }
}
