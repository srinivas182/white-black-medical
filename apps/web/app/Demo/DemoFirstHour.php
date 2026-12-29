<?php

declare(strict_types=1);

namespace App\Demo;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\FirstHour\Arrival;
use App\FirstHour\ArrivalBook;
use App\FirstHour\ArrivalTask;
use App\FirstHour\HourFormDesk;
use App\Identity\Phone;
use App\Updates\Update;
use App\Updates\Updates;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** The emergency department of a made-up hospital. Sets, minutes and the order of the handover are examples. No doctor has read them. */
final readonly class DemoFirstHour
{
    public function __construct(private Updates $updates, private Team $team, private ArrivalBook $book, private HourFormDesk $forms) {}

    /**
     * @param  string  $nurse  Phone of a nurse there. Empty: made up
     * @param  string  $doctor  Phone of a doctor. Empty: made up
     */
    public function fill(Centre $centre, StaffMember $owner, string $nurse, string $doctor): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");
        $row = Update::query()->firstOrNew(['key' => ArrivalBook::UPDATE], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        $this->updates->forget();
        // The role of the emergency department belongs to the package of a hospital.
        $centre->update(['package' => 'hospital']);
        $who = function (string $phone, string $name, string $role) use ($owner): StaffMember {
            $m = $this->team->invite($phone === '' ? Phone::madeUp() : Phone::from($phone), $name, [$role], $owner);
            $m->update(['status' => 'active']);

            return $m;
        };
        $sister = $who($nurse, 'Sister Lerato Maseko', 'emergency-nurse-and-doctor');
        $brother = $who('', 'Brother Johan Smit', 'emergency-nurse-and-doctor');
        $boss = $who($doctor, 'Dr Ayesha Khan', 'doctor-and-solo-gp');
        $second = $who('', 'Dr Sizwe Mabena', 'ward-doctor');
        $line = fn (string $kind, string $words, ?int $minutes = null): array => ['kind' => $kind, 'words' => $words, 'minutes' => $minutes, 'help' => '', 'must' => false];
        $part = fn (string $words, string $help, bool $must = true): array => ['kind' => 'field', 'words' => $words, 'minutes' => null, 'help' => $help, 'must' => $must];
        $signed = fn (string $kind, string $name, array $lines): string => $this->at(now()->subDays(60), function () use ($kind, $name, $lines, $second, $boss): string {
            /** @var 'set'|'handover' $kind */
            /** @var list<array{kind: string, words: string, minutes: ?int, help: string, must: bool}> $lines */
            $form = $this->forms->save($kind, null, $name, $lines, $second);
            $this->forms->sign($form->id, $boss);

            return $form->id;
        });
        $chest = $signed('set', 'Example: pain in the chest', [$line('measure', 'Pressure, pulse and oxygen', 5), $line('test', 'Heart trace', 10), $line('task', 'Show the heart trace to a doctor', 15), $line('test', 'Blood test, tubes as the laboratory wrote', 30), $line('task', 'Ask what the person takes at home')]);
        $fall = $signed('set', 'Example: a fall or an accident', [$line('measure', 'All numbers, also how awake', 5), $line('task', 'Look at the whole body, with a second person', 15), $line('test', 'Ask for pictures', 30), $line('task', 'Keep warm')]);
        $signed('handover', 'Order of the handover', [$part('Who and why', 'name or what is known, and why the person came'), $part('What happened until now', 'with the times'), $part('What was given', 'if nothing, write that'), $part('How the person is now', 'the newest numbers'), $part('What waits', 'lines that are open, answers that are missing'), $part('Family', 'who knows about it', false)]);
        $this->at(now()->subDays(1), fn () => $this->forms->save('set', null, 'Example: a child with fever', [$line('measure', 'Temperature and breaths', 10), $line('task', 'Ask what the child drank today')], $boss));

        // Eight weeks before.
        foreach (range(0, 25) as $i) {
            $come = now()->subDays(54 - 2 * $i)->subMinutes(31 * $i);
            $name = ['Anna Fourie', 'Joseph Mabaso', 'Nomsa Tshabalala', 'Peter Naidoo', 'Thandeka Cele'][$i % 5];
            $a = $this->at($come, fn (): Arrival => $this->book->come($this->key(), ['name' => $name, 'age' => (string) (22 + 3 * $i % 60), 'sex' => $i % 2 ? 'male' : 'female'], 'Made-up example', $i % 3 ? 'car' : 'foot', 0, $sister));
            $this->at($come->copy()->addMinutes(2 + $i % 5), fn () => $this->book->set($a->id, $i % 2 ? $chest : $fall, $this->key(), $sister));
            $this->at($come->copy()->addMinutes(4 + $i % 6), fn () => $this->measured($a, ['pulse' => 70 + $i, 'systolic' => 120 + $i, 'diastolic' => 80, 'oxygen' => 97], $sister));

            if ($i % 6 === 4) {
                $this->at($come->copy()->addMinutes(50), fn () => $this->book->off($a->id, 'home', null, true, $sister));

                continue;
            }

            $this->at($come->copy()->addMinutes(35 + $i % 14), fn () => $this->hand($a, ['Ward A', 'Theatre 2', 'Heart unit'][$i % 3], $sister));
            $this->at($come->copy()->addMinutes(41 + $i % 14), fn (): Arrival => $this->book->take($a->id, $this->book->newest($a), $second));
        }

        // Now: one with something late, one whose handover waits, one who has just come.
        $late = $this->at(now()->subMinutes(24), fn (): Arrival => $this->book->come($this->key(), ['name' => '', 'age' => '50', 'sex' => 'male'], 'Made-up example: pain in the chest since this morning', 'car', 0, $sister));
        $this->at(now()->subMinutes(22), fn () => $this->book->set($late->id, $chest, $this->key(), $sister));
        $this->at(now()->subMinutes(20), fn () => $this->measured($late, ['systolic' => 158, 'diastolic' => 96, 'pulse' => 104, 'oxygen' => 94, 'awake' => 'alert'], $sister));
        $this->at(now()->subMinutes(15), fn () => $this->done($late, 'Heart trace', $brother));
        $this->at(now()->subMinutes(7), fn () => $this->book->measured($late->id, ['systolic' => 149, 'diastolic' => 92, 'pulse' => 96, 'oxygen' => 97], null, $this->key(), $brother));
        $waits = $this->at(now()->subMinutes(47), fn (): Arrival => $this->book->come($this->key(), ['name' => 'Yusuf Ismail', 'age' => '55', 'sex' => 'male'], 'Made-up example: fell on the stairs', 'foot', 0, $brother));
        $this->at(now()->subMinutes(45), fn () => $this->book->set($waits->id, $fall, $this->key(), $brother));
        $this->at(now()->subMinutes(43), fn () => $this->measured($waits, ['systolic' => 131, 'diastolic' => 84, 'pulse' => 88, 'oxygen' => 98, 'awake' => 'alert'], $brother));

        foreach (['Look at the whole body, with a second person' => 34, 'Ask for pictures' => 21, 'Keep warm' => 40] as $words => $ago) {
            $this->at(now()->subMinutes($ago), fn () => $this->done($waits, $words, $brother));
        }

        $this->at(now()->subMinutes(5), fn () => $this->hand($waits, null, $brother));
        $this->at(now()->subMinutes(2), fn (): Arrival => $this->book->come($this->key(), ['name' => 'Lindiwe Zulu', 'age' => '31', 'sex' => 'female'], 'Made-up example: a deep cut in the hand', 'car', 0, $sister));
    }

    /** @param  array<string, int|string>  $values */
    private function measured(Arrival $a, array $values, StaffMember $by): void
    {
        $this->book->measured($a->id, $values, ArrivalTask::query()->where(['arrival_id' => $a->id, 'kind' => 'measure'])->whereNull('done_at')->first()?->id, $this->key(), $by);
    }

    private function done(Arrival $a, string $words, StaffMember $by): void
    {
        $task = ArrivalTask::query()->where('arrival_id', $a->id)->get()->firstWhere('words', $words);
        $task === null || $this->book->end($a->id, $task->id, true, null, $by);
    }

    private function hand(Arrival $a, ?string $goes, StaffMember $by): void
    {
        $words = ['Made-up example, see the name on top', 'Came in, was looked at, all numbers are in the list', 'Nothing was given', 'Awake, talks, the newest numbers stand in the list', 'The answer about the pictures is missing', ''];
        $form = $this->forms->handover();
        $this->book->hand($a->id, $form?->id, array_map(fn (array $l, int $i): array => ['title' => $l['words'], 'words' => $words[$i] ?? ''], $form->lines ?? [], array_keys($form->lines ?? [])), $goes, $this->key(), $by);
    }

    private function key(): string
    {
        return (string) str()->uuid();
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    private function at(Carbon $when, Closure $work): mixed
    {
        $before = Carbon::getTestNow();

        try {
            Carbon::setTestNow($when);

            return $work();
        } finally {
            Carbon::setTestNow($before);
        }
    }
}
