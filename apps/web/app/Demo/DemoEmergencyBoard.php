<?php

declare(strict_types=1);

namespace App\Demo;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\EmergencyBoard\ArrivalBay;
use App\EmergencyBoard\ArrivalSort;
use App\EmergencyBoard\BoardDesk;
use App\FirstHour\Arrival;
use App\FirstHour\ArrivalBook;
use App\FirstHour\ArrivalLine;
use App\FirstHour\HourForm;
use App\FirstHour\HourFormDesk;
use App\Updates\Update;
use App\Updates\Updates;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Colours and bays of a made-up hospital. Names, order and minutes are invented examples and belong to no real sorting system. */
final readonly class DemoEmergencyBoard
{
    public function __construct(private Updates $updates, private BoardDesk $desk, private ArrivalBook $book, private HourFormDesk $forms) {}

    public function fill(Centre $centre): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");
        $row = Update::query()->firstOrNew(['key' => BoardDesk::UPDATE], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        $this->updates->forget();
        $all = StaffMember::query()->get()->keyBy('name');
        [$sister, $boss, $second] = [$all->firstOrFail('name', 'Sister Lerato Maseko'), $all->firstOrFail('name', 'Dr Ayesha Khan'), $all->firstOrFail('name', 'Dr Sizwe Mabena')];
        $line = fn (string $colour, string $name, ?int $minutes, ?int $again): array => ['kind' => $colour, 'words' => $name, 'minutes' => $minutes, 'help' => 'Made-up example. Your hospital writes what it means', 'must' => false, 'again' => $again];
        $form = $this->at(now()->subDays(59), function () use ($line, $boss, $second): HourForm {
            $f = $this->forms->save('sort', null, 'Colours', [$line('red', 'Example one', 0, null), $line('orange', 'Example two', 12, 6), $line('yellow', 'Example three', 45, 20), $line('green', 'Example four', 150, 60)], $second);

            return $this->forms->sign($f->id, $boss);
        });

        foreach (['Bay 1' => false, 'Bay 2' => false, 'Bay 3' => false, 'Bay 4' => false, 'Room for accidents' => false, 'Where people wait' => true] as $name => $many) {
            $this->at(now()->subDays(59), fn () => $this->desk->addBay($name, $many, $boss));
        }

        $bay = ArrivalBay::query()->pluck('id', 'name')->map(fn (mixed $id): string => (string) $id);
        $waits = [0, 12, 45, 150];

        // Weeks before. They have left already, so the desk does not take them any more.
        foreach (Arrival::query()->where('state', '<>', 'on')->orderBy('number')->get() as $i => $a) {
            $place = [2, 3, 1, 2, 0, 3, 2][$i % 7];
            ArrivalSort::unguarded(fn () => ArrivalSort::create(['arrival_id' => $a->id, 'key' => $this->key(), 'form_id' => $form->id, 'line' => (string) ($place + 1), 'words' => '', 'see_by' => $a->came_at->copy()->addMinutes($waits[$place]), 'made_by' => $sister->id, 'created_at' => $a->came_at->copy()->addMinutes(2 + $i % 4)]));
            ArrivalLine::unguarded(fn () => ArrivalLine::create(['arrival_id' => $a->id, 'key' => $this->key(), 'kind' => 'doctor', 'body' => ['name' => 'Dr Sizwe Mabena'], 'made_by' => $sister->id, 'created_at' => $a->came_at->copy()->addMinutes([0, 9, 21, 28][$place] + $i % 6)]));
        }

        $come = fn (int $ago, string $name, string $age, string $sex, string $what): Arrival => $this->at(now()->subMinutes($ago), fn (): Arrival => $this->book->come($this->key(), ['name' => $name, 'age' => $age, 'sex' => $sex], "Made-up example: {$what}", 'car', 0, $sister));
        $give = fn (Arrival $a, int $ago, int $place, string $words = '') => $this->at(now()->subMinutes($ago), fn () => $this->desk->sort($a->id, $form->id, (string) ($place + 1), $words, $this->key(), $sister));
        $go = fn (Arrival $a, int $ago, string $to) => $this->at(now()->subMinutes($ago), fn () => $this->desk->place($a->id, $bay[$to], $sister));
        /** @var array<string, Arrival> $here */
        $here = Arrival::query()->where('state', 'on')->get()->keyBy(fn (Arrival $a): string => $a->name())->all();
        $man = $here['Unknown man or boy'];
        $give($man, 23, 1, 'Pain in the chest, pale');
        $go($man, 22, 'Bay 1');
        $this->at(now()->subMinutes(12), fn () => $this->desk->doctor($man->id, 'Dr Sizwe Mabena', $this->key(), $sister));
        $fall = $here['Yusuf Ismail'];
        $give($fall, 44, 2);
        $go($fall, 43, 'Bay 2');
        $go($here['Lindiwe Zulu'], 1, 'Where people wait');
        $woman = $come(17, '', '30', 'female', 'found at the taxi rank, answers slowly');
        $give($woman, 15, 1, 'Answers slowly');
        $go($woman, 14, 'Bay 3');
        $known = $come(33, '', '60', 'male', 'fell at the shop');
        $give($known, 31, 2);
        $go($known, 30, 'Where people wait');
        $this->at(now()->subMinutes(9), fn () => $this->book->who($known->id, ['name' => 'Thabo Radebe', 'age' => '63', 'sex' => 'male'], $sister));
        $foot = $come(26, 'Precious Nkosi', '24', 'female', 'a swollen foot');
        $give($foot, 24, 3);
        $go($foot, 23, 'Where people wait');
        // Somebody has left a bay, and nobody has said that it is ready.
        ArrivalBay::query()->whereKey($bay['Bay 4'])->update(['dirty_since' => now()->subMinutes(11)]);
    }

    private function key(): string
    {
        return (string) str()->uuid();
    }

    /**
     * @template T
     *
     * @param  \Closure(): T  $work
     * @return T
     */
    private function at(Carbon $when, \Closure $work): mixed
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
