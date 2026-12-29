<?php

declare(strict_types=1);

namespace App\Demo;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Country\Country;
use App\Identity\Phone;
use App\Notes\Note;
use App\Updates\Update;
use App\Updates\Updates;
use App\Wards\CallDesk;
use App\Wards\RoundDesk;
use App\Wards\Stay;
use App\Wards\WardCall;
use App\Wards\WardCallLine;
use App\Wards\WardOrder;
use App\Wards\WardSet;
use App\Wards\WardSetDesk;
use App\Wards\WardTask;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Two weeks of rounds and calls, and sets of orders. Everything is made up, also the times. After DemoWards. */
final readonly class DemoWardRound
{
    public function __construct(private Updates $updates, private Team $team, private WardSetDesk $sets, private CallDesk $calls) {}

    /** @param  string  $phone  Of a ward doctor. Empty: made up */
    public function fill(Centre $centre, StaffMember $owner, Country $country, string $phone): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");
        $row = Update::query()->firstOrNew(['key' => RoundDesk::UPDATE], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        $this->updates->forget();
        $doctor = $this->team->invite($phone === '' ? Phone::madeUp() : Phone::from($phone), 'Dr Lindiwe Khumalo', ['ward-doctor'], $owner);
        $doctor->update(['status' => 'active']);
        $all = StaffMember::query()->where('status', 'active')->orderBy('id')->get();
        $zulu = $all->firstWhere('name', 'Dr Themba Zulu') ?? $owner;
        $nurse = $all->firstWhere('name', 'Sister Grace Moloi') ?? $owner;
        $this->calls->write(['now' => 10, 'soon' => 60, 'today' => 480], 'Dr Themba Zulu', (string) Phone::madeUp(), 'Made-up example. Real times need your clinical lead', $owner);

        $task = fn (string $words, string $due = 'today'): array => ['kind' => 'task', 'words' => $words, 'test' => null, 'due' => $due];
        $think = fn (string $words): array => ['kind' => 'think', 'words' => $words, 'test' => null, 'due' => ''];
        $first = $this->sets->save(null, 'Made-up example: first day on the ward', [$task('Show the bell, the bathroom and the light', 'now'), $task('Weigh the patient'), $task('Ask what the patient likes to eat'), $think('Whom may we call? Look at the form from home')], $zulu);
        $this->sets->sign($first->id, $doctor);
        $this->sets->save($first->id, 'Made-up example: first day on the ward', [$task('Show the bell, the bathroom and the light', 'now'), $task('Weigh the patient'), $task('Ask what the patient likes to eat'), $task('Ask who comes to visit'), $think('Whom may we call? Look at the form from home')], $zulu);
        $home = $this->sets->save(null, 'Made-up example: the day before going home', [$task('Ask who fetches the patient'), $task('Give back the things from the safe', 'stay'), $think('Is there a visit booked for later?')], $zulu);
        $this->sets->sign($home->id, $doctor);

        $stays = Stay::query()->where('state', 'in')->orderBy('in_at')->orderBy('id')->limit(7)->get()->all();

        // Older days: a note for most, and a call here and there.
        foreach ($stays as $i => $s) {
            foreach (range(1, 13) as $ago) {
                $at = now()->subDays($ago);

                if ($s->in_at === null || $s->in_at > $at || ($i + $ago) % 5 === 0) {
                    continue;
                }

                $this->note($s, $ago % 2 === 0 ? $doctor : $zulu, $country->today()->subDays($ago)->toDateString(), $at);
                ($i + $ago) % 2 === 0 && $this->past($s, $nurse, $doctor, $at, 4 + ($i * 3 + $ago) % 17);
            }

            // Today: two are seen already.
            $i < 2 && $this->note($s, $doctor, $country->today()->toDateString(), now()->subMinutes(40 - $i * 15));
        }

        if (count($stays) < 5) {
            return;
        }

        $set = WardSet::query()->findOrFail($first->id);
        $order = WardOrder::create(['stay_id' => $stays[2]->id, 'patient_id' => $stays[2]->patient_id, 'set_id' => $set->id, 'made_by' => $doctor->id, 'key' => (string) str()->uuid()]);

        foreach (array_filter($set->lines, fn (array $l): bool => $l['kind'] === 'task') as $n => $l) {
            WardTask::create(['stay_id' => $stays[2]->id, 'patient_id' => $stays[2]->patient_id, 'order_id' => $order->id, 'words' => $l['words'], 'due' => $l['due'], 'place' => $n + 1, ...($n === 0 ? ['done_at' => now(), 'done_by' => $nurse->id] : [])]);
        }

        $call = fn (Stay $s, string $urgency, string $what, string $now, string $ask): WardCall => $this->calls->ask($s->id, ['doctor' => $doctor->id, 'urgency' => $urgency, 'what' => $what, 'now' => $now, 'ask' => $ask, 'key' => (string) str()->uuid()], $centre, $nurse);
        $call($stays[2], 'soon', 'He feels dizzy when he gets up, since breakfast', 'Lies down now, and talks normally', 'Please come and look before he walks again');
        $come = $call($stays[3], 'soon', 'The bandage is wet', 'No pain, she says', 'Please look at it');
        $this->calls->step($come->id, 'coming', null, null, $centre, $doctor);
        $call($stays[4], 'today', 'The daughter wants to talk with you', 'Everything is as yesterday', 'A time for a talk this afternoon');
    }

    private function note(Stay $s, StaffMember $by, string $day, Carbon $at): void
    {
        $note = new Note(['patient_id' => $s->patient_id, 'written_by' => $by->id, 'body' => ['found' => 'Made-up example: slept well, no new complaints.', 'plan' => 'Made-up example: go on as before.'], 'closed' => false, 'about_day' => $day, 'key' => (string) str()->uuid()]);
        $note->created_at = $at;
        $note->save();
    }

    private function past(Stay $s, StaffMember $nurse, StaffMember $doctor, Carbon $at, int $minutes): void
    {
        $call = new WardCall(['stay_id' => $s->id, 'patient_id' => $s->patient_id, 'urgency' => 'soon', 'what' => 'Made-up example', 'ask' => 'Please come and look', 'made_by' => $nurse->id, 'doctor_id' => $doctor->id, 'state' => 'here', 'answered_at' => $at->copy()->addMinutes($minutes), 'answered_by' => $doctor->id, 'key' => (string) str()->uuid()]);
        $call->created_at = $at;
        $call->save();

        foreach ([['asked', $nurse->id, 0], ['coming', $doctor->id, $minutes], ['here', $nurse->id, $minutes + 9]] as [$kind, $who, $later]) {
            $line = new WardCallLine(['call_id' => $call->id, 'kind' => $kind, 'to_id' => $kind === 'asked' ? $doctor->id : null, 'made_by' => $who]);
            $line->created_at = $at->copy()->addMinutes($later);
            $line->save();
        }
    }
}
