<?php

declare(strict_types=1);

namespace App\WardStock;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Patients\Patient;
use App\Refusal;
use App\Shelf\Pulls;
use App\Shelf\ShelfBook;
use App\Shelf\ShelfItem;
use App\Shelf\ShelfMove;
use App\Shelf\ShelfName;
use App\Shelf\ShelfPlace;
use App\Shelf\ShelfRules;
use App\Shelf\ShelfStock;
use App\Updates\Updates;
use App\Wards\Stay;
use App\Wards\Ward;
use App\Wards\WardBook;
use App\Wards\WardGate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cupboards of the wards. Everything stands in the book of the shelf, so a batch that is pulled back is found on the wards too.
 * Between shelf and ward it is "on the way": one person gives it, another one receives it.
 */
final readonly class CupboardDesk
{
    public const string UPDATE = 'ward-stock';

    public const string WAY = 'On the way to the wards';

    public function __construct(private WardBook $wards, private ShelfBook $book, private ShelfRules $rules, private Updates $updates, private ActivityLog $log, private WardGate $gate) {}

    public function on(Centre $centre): bool
    {
        return $this->wards->on($centre) && $this->updates->has(ShelfBook::UPDATE, $centre) && $this->updates->has(self::UPDATE, $centre);
    }

    public function open(string $ward, string $name, bool $locked, StaffMember $me): ShelfPlace
    {
        return $this->alone(function () use ($ward, $name, $locked, $me): ShelfPlace {
            $of = Ward::query()->where('active', true)->find($ward) ?? throw ValidationException::withMessages(['ward' => 'Choose a ward that is open.']);
            ShelfPlace::query()->whereRaw('lower(name) = lower(?)', [$name])->exists() && throw ValidationException::withMessages(['name' => 'A place with this name is there already. Write the ward into the name too.']);
            $place = ShelfPlace::create(['name' => $name, 'ward_id' => $of->id, 'locked' => $locked]);
            $this->log->centre($me, 'cupboard.opened', ['what' => $name]);

            return $place;
        });
    }

    public function close(string $id, StaffMember $me): void
    {
        $this->alone(function () use ($id, $me): void {
            $place = self::place($id);
            ShelfStock::query()->where('place_id', $place->id)->where('count', '>', 0)->exists() && throw new Refusal('Something still lies there. Send it back to the shelf first.');
            StockTrip::query()->where('to_id', $place->id)->whereNull('received_at')->exists() && throw new Refusal('Something is on the way to it. Receive it first.');
            $place->update(['off' => true]);
            $this->log->centre($me, 'cupboard.closed', ['what' => $place->name]);
        });
    }

    public function level(string $id, string $item, int $least, int $full, string $key, StaffMember $me): void
    {
        $this->alone(function () use ($id, $item, $least, $full, $key, $me): void {
            $place = self::place($id);
            $of = ShelfItem::query()->where('off', false)->findOrFail($item);
            $full >= $least || throw ValidationException::withMessages(['full' => 'After filling up there cannot be less than the lowest number.']);
            $of->book && ! $place->locked && throw ValidationException::withMessages(['item' => 'This stands in the book for controlled medicines. It belongs into a locked cupboard.']);
            StockLevel::create(['place_id' => $place->id, 'item_id' => $of->id, 'least' => $least, 'full' => $full, 'key' => $key, 'made_by' => $me->id]);
            $this->log->centre($me, 'cupboard.level', ['what' => $of->title(), 'where' => $place->name]);
        });
    }

    /**
     * From the shelf to a ward. What ends first goes first.
     *
     * @param  array<string, int>  $lines  Amount by item
     */
    public function send(string $id, array $lines, string $key, Country $country, StaffMember $me): void
    {
        $this->alone(function () use ($id, $lines, $key, $country, $me): void {
            if (StockTrip::query()->where('key', $key)->exists()) {
                return;
            }

            $place = self::place($id);
            $items = ShelfItem::query()->whereKey(array_keys($lines))->orderBy('id')->get()->keyBy('id');
            $items->count() === count($lines) || throw new Refusal('Something is not on the list of the shelf any more. Load the page again.');

            foreach ($lines as $item => $amount) {
                $of = $items[$item];
                $of->book && ! $place->locked && throw new Refusal("{$of->title()} stands in the book for controlled medicines. It goes only into a locked cupboard.");

                foreach ($this->book->plan($of, $amount, $country) as $pick) {
                    $from = ShelfStock::query()->with(['item', 'place'])->findOrFail($pick['stock']);
                    $this->away($from, $place, $pick['amount'], false, $key, $me);
                }
            }

            $this->log->centre($me, 'cupboard.sent', ['where' => $place->name, 'many' => (string) count($lines)]);
        });
    }

    /** From a ward to the shelf: not needed, ended, or pulled back. */
    public function back(string $id, string $stock, int $amount, string $key, StaffMember $me): void
    {
        $this->alone(function () use ($id, $stock, $amount, $key, $me): void {
            if (StockTrip::query()->where('key', $key)->exists()) {
                return;
            }

            $from = $this->lies($id, $stock);
            $amount > $from->count && throw ValidationException::withMessages(['amount' => "Only {$from->count} are here."]);
            $home = StockTrip::query()->where(['to_id' => $id, 'item_id' => $from->item_id, 'back' => false])->orderByDesc('created_at')->orderByDesc('id')->value('from_id')
                ?? ShelfPlace::query()->whereNull('ward_id')->where(['way' => false, 'off' => false])->orderBy('created_at')->orderBy('id')->value('id') ?? throw new Refusal('The shelf has no place yet. Ask whoever keeps it.');
            $this->away($from, ShelfPlace::query()->whereKey((string) $home)->firstOrFail(), $amount, true, $key, $me);
            $this->log->centre($me, 'cupboard.back', ['what' => $from->item->title(), 'where' => $from->place->name]);
        });
    }

    public function receive(string $trip, int $received, string $words, Centre $centre, StaffMember $me): void
    {
        $this->alone(function () use ($trip, $received, $words, $centre, $me): void {
            $t = StockTrip::query()->findOrFail($trip);
            $to = ShelfPlace::query()->findOrFail($t->to_id);
            $this->mayReceive($t, $to, $centre, $me);
            $t->received_at === null || throw new Refusal('A colleague has received this already.');
            $t->made_by !== $me->id || throw new Refusal('You sent it. Another person has to receive it.');
            $received <= $t->amount || throw ValidationException::withMessages(['received' => "Only {$t->amount} were sent. Count once more."]);
            $received < $t->amount && mb_strlen($words) < 3 && throw ValidationException::withMessages(['words' => 'Count once more. If it is less, write what you see.']);
            $way = ShelfStock::query()->with(['item', 'place'])->findOrFail($t->way_stock_id);
            $received === 0 || $this->bring($way, $to, $received, $t->id, $me);
            $t->update(['received' => $received, 'received_by' => $me->id, 'received_at' => now(), 'received_words' => $words === '' ? null : $words]);
            $this->log->centre($me, $received < $t->amount ? 'cupboard.received_less' : 'cupboard.received', ['what' => $way->item->title(), 'where' => $to->name]);
        });
    }

    /** Less arrived than was sent. Somebody of the shelf looks for it, and says what came out. */
    public function settle(string $trip, bool $found, string $words, string $key, StaffMember $me): void
    {
        $this->alone(function () use ($trip, $found, $words, $key, $me): void {
            $t = StockTrip::query()->findOrFail($trip);
            $t->received_at !== null && $t->received < $t->amount || throw new Refusal('Nothing is missing here.');
            $t->settled_at === null || throw new Refusal('A colleague has finished this already.');
            $way = ShelfStock::query()->with(['item', 'place'])->findOrFail($t->way_stock_id);
            $missing = $t->amount - (int) $t->received;
            // Found: it lies where it came from.
            $found ? $this->bring($way, ShelfPlace::query()->findOrFail($t->back ? $t->to_id : $t->from_id), $missing, $key, $me) : $this->book->move($way, 'waste', -$missing, $me, $key, words: "Lost on the way: {$words}");
            $t->update(['settled_as' => $found ? 'found' : 'lost', 'settled_by' => $me->id, 'settled_at' => now(), 'settled_words' => $words]);
            $this->log->centre($me, $found ? 'cupboard.found' : 'cupboard.lost', ['what' => $way->item->title(), 'number' => (string) $missing]);
        });
    }

    /**
     * Taken for one patient. This is not the record of giving a medicine.
     *
     * @param  array<string, int>  $lines  Amount by stock
     */
    public function take(string $stay, string $id, array $lines, string $key, Centre $centre, StaffMember $me): void
    {
        $this->alone(function () use ($stay, $id, $lines, $key, $centre, $me): void {
            if (StockUse::query()->where('key', $key)->exists()) {
                return;
            }

            $s = Stay::query()->findOrFail($stay);
            $s->state === 'in' || throw new Refusal('This stay is over, or there is no bed yet.');
            $place = self::place($id);
            $this->gate->shows($centre, $me, $place->ward_id) || throw new Refusal('This cupboard belongs to another ward.');
            $today = Country::of($centre->country)->today()->toDateString();

            foreach ($lines as $stock => $amount) {
                $of = $this->lies($place->id, (string) $stock);

                match (true) {
                    Pulls::isPulled($of->item, $of->batch) => throw new Refusal("Batch {$of->batch} of {$of->item->title()} was pulled back. Do not use it. Send it back to the shelf."),
                    $of->ends_on !== null && $of->ends_on < $today => throw new Refusal("{$of->item->title()} has ended. Do not use it. Send it back to the shelf."),
                    $amount > $of->count => throw new Refusal("Only {$of->count} of {$of->item->title()} stand in the book here. Nothing is written down. Count the cupboard, then write it again."),
                    default => null,
                };
                $move = $this->book->move($of, 'ward', -$amount, $me, $key, patientId: $s->patient_id);
                StockUse::create(['stay_id' => $s->id, 'patient_id' => $s->patient_id, 'item_id' => $of->item_id, 'stock_id' => $of->id, 'move_id' => $move->id, 'amount' => $amount, 'day' => $today, 'key' => $key, 'made_by' => $me->id]);
            }

            $this->log->centre($me, 'cupboard.taken', ['person' => $this->person($s->patient_id), 'many' => (string) count($lines)], patientId: $s->patient_id);
        });
    }

    /** Written by mistake: it lies in the cupboard again, with a line of its own. */
    public function undo(string $stay, string $use, string $words, string $key, StaffMember $me): void
    {
        $this->alone(function () use ($stay, $use, $words, $key, $me): void {
            $u = StockUse::query()->where('stay_id', $stay)->findOrFail($use);
            $u->undone_at === null || throw new Refusal('A colleague has taken this back already.');
            $this->book->move(ShelfStock::query()->with(['item', 'place'])->findOrFail($u->stock_id), 'back', $u->amount, $me, $key, words: $words, patientId: $u->patient_id);
            $u->update(['undone_at' => now(), 'undone_by' => $me->id, 'undone_words' => $words]);
            $this->log->centre($me, 'cupboard.untaken', ['person' => $this->person($u->patient_id)], patientId: $u->patient_id);
        });
    }

    /**
     * Counted by hand, without the number of the book on the screen. A difference needs a reason.
     *
     * @param  array<string, array{found: ?int, why: string}>  $lines  By stock. Null: not counted
     * @return int How many did not fit
     */
    public function count(string $id, array $lines, string $key, StaffMember $me): int
    {
        return $this->alone(function () use ($id, $lines, $key, $me): int {
            $known = StockCount::query()->where('key', $key)->first();

            if ($known !== null) {
                return $known->differences;
            }

            $place = self::place($id);
            $lines = array_filter($lines, fn (array $l): bool => $l['found'] !== null);
            $lines !== [] || throw new Refusal('Count at least one line.');
            [$errors, $different] = [[], []];

            foreach (ShelfStock::query()->with(['item', 'place'])->where('place_id', $place->id)->whereKey(array_keys($lines))->orderBy('id')->get() as $of) {
                ['found' => $found, 'why' => $why] = $lines[$of->id];

                if ($found === $of->count) {
                    continue;
                }

                mb_strlen($why) < 3 ? $errors["lines.{$of->id}"] = "In the book there are {$of->count}. Count once more, and say why it is different." : $different[] = [$of, (int) $found, $why];
            }

            $errors === [] || throw ValidationException::withMessages($errors);

            foreach ($different as [$of, $found, $why]) {
                $before = $of->count;
                $this->book->move($of, 'count', $found - $before, $me, $key, words: $why);
                $this->log->centre($me, $of->item->book ? 'shelf.book_differs' : 'shelf.counted', ['what' => $of->item->title(), 'before' => (string) $before, 'now' => (string) $found]);
            }

            StockCount::create(['place_id' => $place->id, 'lines' => count($lines), 'differences' => count($different), 'key' => $key, 'made_by' => $me->id]);
            $different === [] && $this->log->centre($me, 'cupboard.counted', ['where' => $place->name]);

            return count($different);
        });
    }

    public function waste(string $id, string $stock, int $amount, string $why, string $words, string $key, StaffMember $me): void
    {
        $this->alone(function () use ($id, $stock, $amount, $why, $words, $key, $me): void {
            if (ShelfMove::query()->where('key', $key)->exists()) {
                return;
            }

            $of = $this->lies($id, $stock);
            // When these are destroyed the law wants witnesses. That happens at the pharmacy, not on a ward.
            $of->item->book && throw new Refusal('This stands in the book for controlled medicines. Send it back to the pharmacy, also when it is broken.');
            $amount > $of->count && throw ValidationException::withMessages(['amount' => "Only {$of->count} are here."]);
            $this->book->move($of, 'waste', -$amount, $me, $key, words: implode('. ', array_filter([$this->rules->waste($why), $words])));
            $this->log->centre($me, 'shelf.waste', ['what' => $of->item->title(), 'number' => (string) $amount]);
        });
    }

    /** "I have seen it too". Never of the same person. */
    public function second(int $move, Centre $centre, StaffMember $me): void
    {
        $this->alone(function () use ($move, $centre, $me): void {
            $of = self::waits()->with('stock.place')->find($move);

            if ($of === null) {
                ShelfMove::query()->findOrFail($move);

                throw new Refusal('It has a second name already, or needs none.');
            }

            $of->stock->place->ward_id !== null && ! $this->gate->shows($centre, $me, $of->stock->place->ward_id) && throw new Refusal('This cupboard belongs to another ward.');
            // What was lost on the way is a matter of the shelf.
            $of->stock->place->way && ! $me->may(Ability::FillCupboards) && throw new Refusal('The pharmacy looks at this one.');
            $of->staff_member_id !== $me->id || throw new Refusal('You wrote this line. Somebody else has to look at it.');
            ShelfName::create(['move_id' => $of->id, 'staff_member_id' => $me->id]);
            $this->log->centre($me, 'shelf.second', ['what' => $of->item->title()]);
        });
    }

    /** @return Builder<ShelfMove> Lines on a ward, or lost on the way, that still need a second name */
    public static function waits(): Builder
    {
        return ShelfMove::query()->whereNotIn('kind', ShelfMove::INSIDE)->whereDoesntHave('second')->whereHas('stock.place', fn (Builder $q) => $q->where(fn (Builder $q) => $q->whereNotNull('ward_id')->orWhere('way', true)))
            ->where(fn (Builder $q) => $q->whereHas('stock.place', fn (Builder $q) => $q->where('locked', true))->orWhereHas('item', fn (Builder $q) => $q->where('book', true)));
    }

    /** Whoever fills them up works for all wards. */
    public function sees(string $id, Centre $centre, StaffMember $me): bool
    {
        $place = ShelfPlace::query()->whereNotNull('ward_id')->find($id);

        return $place !== null && ($me->may(Ability::FillCupboards) || $this->gate->shows($centre, $me, $place->ward_id));
    }

    public static function place(string $id): ShelfPlace
    {
        $place = ShelfPlace::query()->whereNotNull('ward_id')->findOrFail($id);

        return $place->off ? throw new Refusal('This cupboard is closed.') : $place;
    }

    private function mayReceive(StockTrip $t, ShelfPlace $to, Centre $centre, StaffMember $me): void
    {
        $t->back ? $me->may(Ability::FillCupboards) || throw new Refusal('Somebody of the pharmacy or the shelf receives this.')
            : ($me->may(Ability::UseCupboards) && $this->gate->shows($centre, $me, $to->ward_id)) || throw new Refusal('Somebody of the ward receives this.');
    }

    private function away(ShelfStock $from, ShelfPlace $to, int $amount, bool $back, string $key, StaffMember $me): void
    {
        $way = ShelfPlace::query()->where('way', true)->first() ?? ShelfPlace::create(['name' => self::WAY, 'way' => true]);
        $on = $this->bring($from, $way, $amount, $key, $me);
        StockTrip::create(['item_id' => $from->item_id, 'from_id' => $from->place_id, 'to_id' => $to->id, 'way_stock_id' => $on->id, 'back' => $back, 'amount' => $amount, 'key' => $key, 'made_by' => $me->id]);
    }

    private function bring(ShelfStock $from, ShelfPlace $to, int $amount, string $key, StaffMember $me): ShelfStock
    {
        $amount <= $from->count || throw new Refusal("Only {$from->count} of {$from->item->title()} are here. Load the page again.");
        $there = $this->book->at($from->item, $to->id, $from->batch, $from->ends_on);
        $this->book->move($from, 'out', -$amount, $me, $key, words: $to->name);
        $this->book->move($there, 'here', $amount, $me, $key, words: $from->place->name);

        return $there;
    }

    private function lies(string $place, string $stock): ShelfStock
    {
        self::place($place);

        return ShelfStock::query()->with(['item', 'place'])->where('place_id', $place)->findOrFail($stock);
    }

    private function person(string $id): string
    {
        return Patient::query()->withoutGlobalScope('real')->findOrFail($id)->name();
    }

    /**
     * One change after the other in the whole shelf, so the balance always fits.
     *
     * @template T
     *
     * @param  \Closure(): T  $work
     * @return T
     */
    private function alone(\Closure $work): mixed
    {
        return DB::transaction(function () use ($work): mixed {
            $this->book->oneByOne();

            return $work();
        });
    }
}
