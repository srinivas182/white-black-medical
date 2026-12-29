<?php

declare(strict_types=1);

namespace App\Demo;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Country\Country;
use App\Identity\Phone;
use App\Shelf\ShelfBook;
use App\Shelf\ShelfItem;
use App\Shelf\ShelfMove;
use App\Shelf\ShelfPlace;
use App\Shelf\ShelfStock;
use App\Updates\Update;
use App\Updates\Updates;
use App\Wards\Stay;
use App\Wards\StayItem;
use App\Wards\Ward;
use App\WardStock\ChargeDesk;
use App\WardStock\CupboardDesk;
use App\WardStock\StockTrip;
use App\WardStock\StockUse;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Cupboards of two wards, two weeks of taking things out, and a few that wait for somebody. Goods, numbers and prices are made up. After DemoShelf and DemoWards. */
final readonly class DemoWardStock
{
    public function __construct(private Updates $updates, private Team $team, private ShelfBook $book, private CupboardDesk $desk, private ChargeDesk $charges) {}

    /** @param  string  $phone  Of a second nurse. Empty: made up */
    public function fill(Centre $centre, StaffMember $owner, Country $country, string $phone): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");
        $row = Update::query()->firstOrNew(['key' => CupboardDesk::UPDATE], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        $this->updates->forget();
        $second = $this->team->invite($phone === '' ? Phone::madeUp() : Phone::from($phone), 'Sister Naledi Dube', ['ward-nurse'], $owner);
        $keeper = $this->team->invite(Phone::madeUp(), 'Sizwe Khoza', ['stock-and-dispensary'], $owner);
        StaffMember::query()->whereKey([$second->id, $keeper->id])->update(['status' => 'active']);
        $grace = StaffMember::query()->orderBy('id')->get()->firstWhere('name', 'Sister Grace Moloi') ?? $second;
        $items = ShelfItem::query()->get()->keyBy('name');
        $wards = Ward::query()->pluck('id', 'name');
        $today = $country->today();
        $key = fn (): string => (string) str()->uuid();
        $day = 24 * 60;

        // Two weeks ago: own batches for the wards, and the cupboards.
        [$trolley, $safe, $other] = $this->past(13 * $day, function () use ($items, $wards, $today, $country, $owner, $keeper, $grace, $key): array {
            foreach ([['Wound bandage', 'W310', 320, 260], ['Syringe', 'SY88', 640, 400], ['Gloves', 'GL12', 500, 600], ['Exampril', 'EX210', 38, 90], ['Demozol syrup', 'DZ2', -1, 100], ['Invental', 'IV31', 300, 40]] as [$name, $batch, $ends, $amount]) {
                $this->book->put($items[$name], 'Store room', $batch, $today->copy()->addDays($ends)->toDateString(), $amount, 'Demo Wholesaler, 1 Main Road, Demo Town', null, $key(), $country, $keeper);
            }

            $open = fn (string $ward, string $name, bool $locked): string => $this->desk->open($wards[$ward], $name, $locked, $owner)->id;
            $places = [$open('Ward A', 'Ward A, trolley', false), $open('Ward A', 'Ward A, safe', true), $open('Ward B', 'Ward B, cupboard', false)];

            foreach ([[0, 'Wound bandage', 20, 60], [0, 'Syringe', 40, 120], [0, 'Gloves', 60, 200], [0, 'Exampril', 20, 40], [1, 'Invental', 5, 15], [2, 'Wound bandage', 10, 30], [2, 'Syringe', 20, 60], [2, 'Gloves', 40, 100]] as [$i, $name, $least, $full]) {
                $this->desk->level($places[$i], $items[$name]->id, $least, $full, $key(), $owner);
            }

            foreach ([[0, ['Wound bandage' => ['W310', 60], 'Syringe' => ['SY88', 120], 'Gloves' => ['GL12', 200], 'Exampril' => ['EX210', 40], 'Demozol syrup' => ['DZ2', 100]]], [1, ['Invental' => ['IV31', 15]]], [2, ['Wound bandage' => ['W310', 30], 'Syringe' => ['SY88', 60], 'Gloves' => ['GL12', 100]]]] as [$i, $goods]) {
                foreach ($goods as $name => [$batch, $amount]) {
                    $this->direct($places[$i], $items[$name], $batch, $amount, $keeper, $grace, $key());
                }
            }

            return $places;
        });
        $stays = Stay::query()->whereNotNull('in_at')->orderBy('in_at')->orderBy('id')->get();
        $n = 0;

        // What was taken since then, only for people who were here at that hour.
        for ($ago = 12 * $day; $ago > 60; $ago -= 5 * 60) {
            $at = now()->subMinutes($ago);
            $here = $stays->filter(fn (Stay $s): bool => $s->in_at <= $at && ($s->ended_at === null || $s->ended_at > $at))->values();

            if ($here->isEmpty()) {
                continue;
            }

            [$name, $amount] = [['Gloves', 2], ['Syringe', 1], ['Wound bandage', 1], ['Gloves', 4], ['Exampril', 1], ['Syringe', 2]][$n % 6];
            $stay = $here[$n % $here->count()];
            $place = $n % 3 === 2 && $name !== 'Exampril' ? $other : $trolley;
            $this->past($ago, fn () => $this->used($stay, $place, $items[$name], $amount, $n % 2 ? $grace : $second, $country));
            $n % 11 === 5 && $this->past($ago - 20, fn () => $this->desk->waste($place, $this->stock($place, $items['Syringe'])->id, 1, 'broken', '', $key(), $grace));
            $n++;
        }

        $this->past(55, fn (): int => $this->desk->count($trolley, [$this->stock($trolley, $items['Gloves'])->id => ['found' => $this->stock($trolley, $items['Gloves'])->count, 'why' => ''], $this->stock($trolley, $items['Exampril'])->id => ['found' => 14, 'why' => 'Opened, and not written down']], $key(), $grace));
        $in = $stays->where('state', 'in')->values();

        if ($in->count() < 2) {
            return;
        }

        // The locked one: a line with two names, and one that still waits for the second.
        $this->past(9 * 60, fn () => $this->desk->take($in[0]->id, $safe, [$this->stock($safe, $items['Invental'])->id => 1], $key(), $centre, $grace));
        $this->past(9 * 60 - 5, fn () => $this->desk->second(ShelfMove::query()->where('kind', 'ward')->where('item_id', $items['Invental']->id)->orderBy('id')->sole()->id, $centre, $second));
        $this->past(40, fn () => $this->desk->take($in[0]->id, $safe, [$this->stock($safe, $items['Invental'])->id => 1], $key(), $centre, $grace));
        $this->past(35, fn () => $this->desk->take($in[0]->id, $trolley, [$this->stock($trolley, $items['Wound bandage'])->id => 2, $this->stock($trolley, $items['Gloves'])->id => 4, $this->stock($trolley, $items['Syringe'])->id => 1], $key(), $centre, $second));
        // On the way now, and one time less arrived than was sent.
        $this->past(180, fn () => $this->desk->send($other, [$items['Gloves']->id => 30], $key(), $country, $keeper));
        $this->past(150, fn () => $this->desk->receive(StockTrip::query()->whereNull('received_at')->sole()->id, 24, 'Only 24 in the bag', $centre, $grace));
        $this->past(25, fn () => $this->desk->send($trolley, [$items['Exampril']->id => 26], $key(), $country, $keeper));

        if ($this->charges->on($centre)) {
            $price = StayItem::query()->where('name', 'Bandage, one piece')->value('id');
            is_string($price) && $this->charges->link($items['Wound bandage']->id, $price, $key(), $owner);
            $this->charges->link($items['Gloves']->id, null, $key(), $owner);
        }
    }

    /** From the store room into a cupboard, received at once. */
    private function direct(string $place, ShelfItem $item, string $batch, int $amount, StaffMember $from, StaffMember $to, string $key): void
    {
        $this->book->oneByOne();
        $stock = ShelfStock::query()->with(['item', 'place'])->where(['item_id' => $item->id, 'batch' => $batch])->whereNotIn('place_id', ShelfPlace::wards())->firstOrFail();
        $there = $this->book->at($item, $place, $stock->batch, $stock->ends_on);
        $this->book->move($stock, 'out', -$amount, $from, $key, words: 'To the ward');
        $this->book->move($there, 'here', $amount, $to, $key, words: $stock->place->name);
    }

    /** Also for people who have gone home since. */
    private function used(Stay $stay, string $place, ShelfItem $item, int $amount, StaffMember $by, Country $country): void
    {
        $this->book->oneByOne();
        $stock = $this->stock($place, $item);
        $key = (string) str()->uuid();

        if ($stock->count <= $amount) {
            return;
        }

        $move = $this->book->move($stock, 'ward', -$amount, $by, $key, patientId: $stay->patient_id);
        StockUse::create(['stay_id' => $stay->id, 'patient_id' => $stay->patient_id, 'item_id' => $item->id, 'stock_id' => $stock->id, 'move_id' => $move->id, 'amount' => $amount, 'day' => $country->today()->toDateString(), 'key' => $key, 'made_by' => $by->id]);
    }

    private function stock(string $place, ShelfItem $item): ShelfStock
    {
        return ShelfStock::query()->with(['item', 'place'])->where(['place_id' => $place, 'item_id' => $item->id])->orderByDesc('count')->firstOrFail();
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    private function past(int $minutes, Closure $work): mixed
    {
        $before = Carbon::getTestNow();

        try {
            Carbon::setTestNow(now()->subMinutes($minutes));

            return $work();
        } finally {
            Carbon::setTestNow($before);
        }
    }
}
