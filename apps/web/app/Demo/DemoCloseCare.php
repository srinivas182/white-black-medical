<?php

declare(strict_types=1);

namespace App\Demo;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\HourChart\CareSheet;
use App\HourChart\HourChart;
use App\HourChart\HourDesk;
use App\HourChart\HourLine;
use App\HourChart\SheetDesk;
use App\LastDays\StepDesk;
use App\LastDays\WordDesk;
use App\Updates\Update;
use App\Updates\Updates;
use App\Wards\Stay;
use Illuminate\Support\Facades\DB;

/** After DemoWardNurse. Every line, number, wish, decision and step is invented, and no doctor and no lawyer has read them. */
final readonly class DemoCloseCare
{
    public function __construct(private Updates $updates, private SheetDesk $sheets, private WordDesk $words, private StepDesk $steps) {}

    public function fill(Centre $centre, StaffMember $owner): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");

        foreach ([HourDesk::UPDATE, WordDesk::UPDATE] as $key) {
            $row = Update::query()->firstOrNew(['key' => $key], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
            $row->state === 'done' || in_array($centre->id, $row->first, true) || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        }

        $this->updates->forget();
        $all = StaffMember::query()->where('status', 'active')->orderBy('id')->get();
        $nurse = $all->firstWhere('name', 'Sister Grace Moloi') ?? $owner;
        $other = $all->first(fn (StaffMember $m): bool => str_starts_with($m->name, 'Sister') && $m->id !== $nurse->id) ?? $owner;
        $doctor = $all->firstWhere('name', 'Dr Lindiwe Khumalo') ?? $owner;
        $key = fn (): string => (string) str()->uuid();
        $line = fn (int $i, string $title, string $kind, string $unit = ''): array => ['key' => "l{$i}", 'title' => $title, 'kind' => $kind, 'unit' => $unit];
        $this->sheets->save('hours', null, 'Made-up example: every hour', ['every' => 60, 'lines' => [$line(1, 'Example: drip', 'in', 'ml'), $line(2, 'Example: drinks', 'in', 'ml'), $line(3, 'Example: urine', 'out', 'ml'), $line(4, 'Example: number of a machine', 'number', ''), $line(5, 'Example: lies on', 'words')]], $owner);
        $sheet = $this->sheets->sign(CareSheet::query()->where('kind', 'hours')->sole()->id, $doctor);
        $this->sheets->save('last', null, 'When somebody has died', ['steps' => array_map(fn (array $s, int $i): array => ['key' => 's'.($i + 1), 'words' => $s[0], 'who' => $s[1], 'paper' => $s[2]], $steps = [
            ['Example: a doctor talks with the family, by voice', 'Doctor', false], ['Example: ask about faith and customs, and make room for them', 'Nurse', false], ['Example: fill in the paper that the law wants', 'Doctor', true], ['Example: write down what the family takes with them', 'Nurse', false], ['Example: tell the doctor at home', 'Office', false],
        ], array_keys($steps))], $owner);
        $this->sheets->sign(CareSheet::query()->where('kind', 'last')->sole()->id, $doctor);
        $stays = Stay::query()->where('state', 'in')->orderBy('in_at')->orderBy('id')->limit(6)->get()->all();

        foreach (array_slice($stays, 2, 2) as $n => $s) {
            $begun = HourDesk::slot(now()->subHours($n === 0 ? 14 : 5), 60);
            $s->in_at === null || $s->in_at->lte($begun) || $begun = HourDesk::slot($s->in_at, 60);
            $chart = HourChart::create(['stay_id' => $s->id, 'sheet_id' => $sheet->id, 'key' => $key(), 'began_by' => $nurse->id, 'began_at' => $begun]);
            $lies = ['the back', 'the left side', 'the right side'];

            for ([$at, $i] = [$begun->copy(), 0]; $at->copy()->addHour()->lte(now()); $at->addHour(), $i++) {
                if ($n === 0 && $i === 11) {
                    continue;
                }

                $l = new HourLine(['chart_id' => $chart->id, 'key' => $key(), 'hour' => $at->copy(), 'body' => ['values' => ['l1' => '80', ...($i % 3 === 0 ? ['l2' => (string) (100 + $i * 5)] : []), 'l3' => (string) (45 + ($i * 13) % 40), 'l4' => (string) (8 + $i % 4), ...($i % 2 === 0 ? ['l5' => $lies[intdiv($i, 2) % 3]] : [])], 'note' => $i === 4 ? 'Made-up example: slept well' : '', 'why' => ''], 'staff_id' => $i % 8 < 4 ? $nurse->id : $other->id]);
                $l->created_at = $at->copy()->addMinutes(6);
                $l->save();
            }
        }

        if (isset($stays[2], $stays[3])) {
            [$one, $two] = [$stays[2]->id, $stays[3]->id];
            $this->words->wish($one, 'matters', 'I want to hear my grandchildren sing once more.', 'The patient', $key(), $nurse);
            $this->words->wish($one, 'with', 'My daughter, day and night.', 'The patient', $key(), $nurse);
            $this->words->wish($one, 'customs', 'Please call our pastor. The family prays together.', 'Her daughter', $key(), $nurse);
            $this->words->decide($one, "Made-up example: we stay on this ward and do not move to another hospital.\nWhat goes on: medicine against pain, washing, turning, and somebody who sits there.", 'Made-up example: with the patient and her daughter, this morning. She said: I want to stay here.', Country::of($centre->country)->today()->addDays(2)->toDateString(), $key(), $owner);
            $this->words->agree($one, $this->words->decisions($one, Country::of($centre->country))[0]['id'], $key(), $doctor);
            $this->words->decide($two, 'Made-up example: no more blood tests in the night, unless something changes. All other care goes on.', 'Made-up example: with the patient.', Country::of($centre->country)->today()->addDay()->toDateString(), $key(), $owner);
        }

        // Two made-up people who have died here.
        foreach (Stay::query()->where('state', 'gone')->where('way', 'home')->orderByDesc('ended_at')->orderBy('id')->skip(3)->limit(2)->get() as $n => $s) {
            $s->update(['way' => 'died', 'ended_at' => now()->subHours($n === 0 ? 5 : 30)]);
            $at = ($s->ended_at ?? now())->copy()->subMinutes(40)->setTimezone(Country::of($centre->country)->timezone)->format('Y-m-d H:i');
            $this->steps->time($s->id, $at, $doctor->name, '', $key(), $nurse);
            $this->steps->step($s->id, 's1', 'done', 'Made-up example: her son was here', $key(), $doctor);

            foreach ($n === 0 ? [] : ['s2', 's3', 's4', 's5'] as $step) {
                $this->steps->step($s->id, $step, $step === 's5' ? 'skip' : 'done', $step === 's5' ? 'Made-up example: there is none' : '', $key(), $nurse);
            }

            $n === 0 || $this->steps->hand($s->id, 'Mr Example Dlamini', 'Made-up undertaker', $other->id, '', $key(), $nurse);
        }
    }
}
