<?php

declare(strict_types=1);

namespace App\Demo;

use App\BeforeOperation\BeforeDesk;
use App\BeforeOperation\OperationLine;
use App\BeforeOperation\OperationSheet;
use App\BeforeOperation\OperationWords;
use App\BeforeOperation\SheetDesk;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Country\Country;
use App\Identity\Phone;
use App\Updates\Update;
use App\Updates\Updates;
use App\Wards\StayPlan;
use Illuminate\Support\Facades\DB;

/** Somebody comes for an operation. After DemoComing. Every word, question and hour is invented, no doctor has read them, and the second language is no translation. */
final readonly class DemoOperations
{
    public function __construct(private Updates $updates, private Team $team, private SheetDesk $sheets, private BeforeDesk $desk) {}

    /**
     * @param  string  $phone  Phone of a surgeon there. Empty: made up
     * @param  string  $patient  Phone of the patient who prepares. Empty: nobody
     */
    public function fill(Centre $centre, StaffMember $owner, Country $country, string $phone, string $patient): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");
        $row = Update::query()->firstOrNew(['key' => BeforeDesk::UPDATE], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        $this->updates->forget();
        $who = function (string $phone, string $name, string $role) use ($owner): StaffMember {
            $m = $this->team->invite($phone === '' ? Phone::madeUp() : Phone::from($phone), $name, [$role], $owner);
            $m->update(['status' => 'active']);

            return $m;
        };
        $surgeon = $who($phone, 'Dr Palesa Moloi', 'surgeon');
        $sleep = $who('', 'Dr Ravi Pillay', 'anaesthetist');
        $nurse = $who('', 'Sister Zodwa Khumalo', 'theatre-nurse');
        $part = fn (string $key, string $title, string $words): array => ['key' => $key, 'title' => $title, 'words' => $words];
        $sheet = function (string $name) use ($part, $sleep, $surgeon): OperationSheet {
            $s = $this->sheets->save(null, $name, [
                'parts' => [$part('what', 'What will be done', "Made-up example, no doctor has read it.\nHere your hospital writes in short sentences what the doctor does, how long it takes, and that you sleep."), $part('risks', 'What can go wrong', 'Made-up example. Here your hospital writes what happens often, what happens rarely, and what is bad.'), $part('other', 'What else is possible', 'Made-up example. Here your hospital writes what can be done without this operation.'), $part('without', 'What happens without the operation', 'Made-up example. Here your hospital writes what happens if you wait or say no.'), $part('medicines', 'Your medicines before the day', 'Made-up example. Here your hospital writes which medicines you take on the day, and which ones you ask about.')],
                'questions' => [['key' => '1', 'words' => 'Example: did you sleep for an operation before?', 'kind' => 'yesno', 'tell' => ''], ['key' => '2', 'words' => 'Example: was there a problem with it, for you or in your family?', 'kind' => 'yesno', 'tell' => 'yes'], ['key' => '3', 'words' => 'Example: do you have loose teeth?', 'kind' => 'yesno', 'tell' => ''], ['key' => '4', 'words' => 'Example: who takes you home?', 'kind' => 'words', 'tell' => '']],
                'stops' => [['key' => '1', 'words' => 'Example: food', 'minutes' => 540], ['key' => '2', 'words' => 'Example: tea with milk', 'minutes' => 300], ['key' => '3', 'words' => 'Example: water', 'minutes' => 150]],
            ], $sleep);
            $this->sheets->sign($s->id, $surgeon);

            return $s;
        };
        $first = $sheet('Example: small operation at the knee');
        $sheet('Example: operation at the eye');
        $same = fn (string $words): string => "[isiZulu, made up] {$words}";
        $this->sheets->translate($first->id, 'zu', ['name' => $same($first->name), 'parts' => collect($first->body['parts'])->keyBy('key')->map(fn (array $p): array => ['title' => $same($p['title']), 'words' => $same($p['words'])])->all(), 'questions' => array_map($same, array_column($first->body['questions'], 'words', 'key')), 'stops' => array_map($same, array_column($first->body['stops'], 'words', 'key'))], $nurse);
        $this->sheets->check(OperationWords::query()->where('sheet_id', $first->id)->sole()->id, $sleep);

        foreach (StayPlan::query()->with('patient')->where('state', 'planned')->where('day', '>', $country->today()->toDateString())->orderBy('day')->orderBy('id')->get() as $plan) {
            $name = $plan->patient->first_name;

            if (! in_array($name, ['Zinhle', 'Farouk', 'Miriam', 'Nomvula'], true)) {
                continue;
            }

            $o = $this->desk->begin($plan->id, $first->id, $name === 'Miriam' ? null : "{$plan->day} 10:30", $centre, $surgeon);
            $o->update(['tell' => null]);
            $say = fn (string $kind, array $body) => $this->desk->say($o->id, $first->id, match ($kind) {
                'answers', 'times', 'read' => $kind, default => 'ask'
            }, $body, $plan->patient->name(), (string) str()->uuid());

            if ($name === 'Farouk') {
                $say('answers', ['1' => 'yes', '2' => 'yes', '3' => 'no', '4' => 'My son']);
                $say('times', ['at' => (int) $o->at?->getTimestamp()]);
                $say('read', ['lang' => 'zu']);
                $say('ask', ['words' => 'Example: can I walk alone on the same day?']);
            }

            if ($name === 'Zinhle') {
                $say('answers', ['1' => 'no', '2' => 'unknown', '3' => 'no', '4' => 'My sister']);
                $line = OperationLine::query()->where('operation_id', $o->id)->sole();
                $this->desk->seen($o->id, $line->id, 'Example: called her, the mother had no problem.', (string) str()->uuid(), $nurse);
            }

            if ($name === 'Nomvula') {
                $say('ask', ['words' => 'Example: may my daughter wait with me?']);
                $this->desk->reply($o->id, OperationLine::query()->where('operation_id', $o->id)->sole()->id, 'Example: yes, until you go to sleep.', (string) str()->uuid(), $nurse, $centre);
            }
        }
    }
}
