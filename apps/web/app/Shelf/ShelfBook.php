<?php

declare(strict_types=1);

namespace App\Shelf;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Care\Treatment;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Refusal;
use App\Safety\NoticeDesk;
use App\Tenancy\CentreContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The shelf of a centre. Every change is a line that stays. One change after the other in a centre,
 * so the balance in the book always fits, also when two people tap at the same moment.
 */
final readonly class ShelfBook
{
    public const string UPDATE = 'shelf';

    public function __construct(private ShelfRules $rules, private ActivityLog $log, private CentreContext $context) {}

    /** @param  array{name: string, strength: string, unit: string, schedule: ?string, book: bool, least: int, code: ?string, product_id?: ?string, off?: bool}  $said */
    public function saveItem(?ShelfItem $item, array $said, StaffMember $by): ShelfItem
    {
        $this->oneByOne();
        $said['book'] = ShelfRules::inBook($said['schedule'], $said['book']);
        $said['book'] && $this->mayBook($by);
        $same = ShelfItem::query()->whereRaw('lower(name) = lower(?) and lower(strength) = lower(?) and unit = ?', [$said['name'], $said['strength'], $said['unit']])->when($item, fn ($q) => $q->whereKeyNot($item?->id))->exists();
        $same && throw ValidationException::withMessages(['name' => 'This is on your list already. Look for it there.']);

        if ($item === null) {
            $item = ShelfItem::create($said);
            $this->log->centre($by, 'shelf.listed', ['what' => $item->title()]);

            return $item;
        }

        $item = ShelfItem::query()->lockForUpdate()->findOrFail($item->id);
        // Old lines keep their meaning: what was counted in tablets stays in tablets, and the book cannot be left.
        $moved = ShelfMove::query()->where('item_id', $item->id)->exists();
        $moved && $said['unit'] !== $item->unit && throw ValidationException::withMessages(['unit' => 'It was counted this way before. Make a new line for another way to count.']);
        $moved && $item->book && ! $said['book'] && throw new Refusal('It stands in the book for controlled medicines. It cannot be taken out of it.');
        $item->update($said);
        $this->log->centre($by, 'shelf.changed', ['what' => $item->title()]);

        return $item;
    }

    public function put(ShelfItem $item, string $place, string $batch, ?string $endsOn, int $amount, string $from, ?string $orderLineId, string $key, Country $country, StaffMember $by): void
    {
        $this->oneByOne();

        if ($this->wasHere($key)) {
            return;
        }

        $item->book && $this->mayBook($by);
        $item->schedule !== null && $batch === '' && throw ValidationException::withMessages(['batch' => 'Type the batch number. Without it nobody can be found when it is pulled back.']);
        $item->schedule !== null && $endsOn === null && throw ValidationException::withMessages(['ends' => 'Type the end date from the box.']);
        $endsOn !== null && $endsOn < $country->today()->toDateString() && throw ValidationException::withMessages(['ends' => 'This date has passed. Do not put it on the shelf.']);
        Pulls::isPulled($item, $batch) && throw new Refusal('This batch was pulled back. Put it aside, not on the shelf.');
        $orderLineId !== null && ShelfMove::query()->where('order_line_id', $orderLineId)->exists() && throw new Refusal('Somebody has put this on the shelf already.');

        // One batch has one end date, at every place.
        $known = ShelfStock::query()->where(['item_id' => $item->id, 'batch_plain' => NoticeDesk::plain($batch)])->where('count', '>', 0)->first();
        $known !== null && $known->ends_on !== $endsOn && throw ValidationException::withMessages(['ends' => 'This batch is here already with another end date. Look at the box again.']);

        $stock = $this->at($item, $this->place($place)->id, $batch, $endsOn);
        $this->move($stock, 'in', $amount, $by, $key, words: $from, orderLineId: $orderLineId);
        $this->log->centre($by, 'shelf.in', ['what' => $item->title()]);
    }

    /**
     * What ends first goes first. Never what has ended or was pulled back.
     *
     * @return list<array{stock: string, amount: int}>
     */
    public function plan(ShelfItem $item, int $amount, Country $country): array
    {
        $left = $amount;
        $picks = [];

        foreach ($this->good($item, $country) as $stock) {
            if ($left === 0) {
                break;
            }

            $picks[] = ['stock' => $stock->id, 'amount' => min($left, $stock->count)];
            $left -= min($left, $stock->count);
        }

        $here = $amount - $left;
        $left > 0 && throw new Refusal("Only {$here} {$item->unit} of {$item->title()} are here.");

        return $picks;
    }

    /** @return Collection<int, ShelfStock> */
    public function good(ShelfItem $item, Country $country): Collection
    {
        $today = $country->today()->toDateString();
        $pulled = Pulls::look([$item]);

        return ShelfStock::query()->with('place')->where('item_id', $item->id)->whereNotIn('place_id', ShelfPlace::wards())->where('count', '>', 0)->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $today))
            ->orderByRaw('ends_on asc nulls last')->orderBy('id')->get()->toBase()->reject(fn (ShelfStock $s): bool => $pulled($item, $s->batch))->values();
    }

    /**
     * Used in a treatment. The person took a box in the hand, so the person says which batch.
     *
     * @param  list<array{stock: string, count: int}>  $used
     */
    public function used(Treatment $treatment, array $used, Country $country, StaffMember $by): void
    {
        $this->oneByOne();
        $today = $country->today()->toDateString();

        foreach (collect($used)->groupBy('stock') as $id => $lines) {
            $stock = ShelfStock::query()->with(['item', 'place'])->findOrFail($id);
            $this->notOfWard($stock->place);
            $count = (int) $lines->sum('count');

            match (true) {
                Pulls::isPulled($stock->item, $stock->batch) => throw new Refusal("Batch {$stock->batch} of {$stock->item->title()} was pulled back. Do not use it."),
                $stock->ends_on !== null && $stock->ends_on < $today => throw new Refusal("{$stock->item->title()} has ended. Do not use it."),
                $count > $stock->count => throw new Refusal("Only {$stock->count} of {$stock->item->title()} are here. Count the shelf again."),
                default => $this->move($stock, 'used', -$count, $by, $treatment->key, patientId: $treatment->patient_id, treatmentId: $treatment->id),
            };
        }
    }

    /** The treatment was never true. So the goods are still here. */
    public function undone(Treatment $old, Treatment $undo, StaffMember $by): void
    {
        $this->oneByOne();

        foreach (ShelfMove::query()->with('stock')->where(['treatment_id' => $old->id, 'kind' => 'used'])->orderBy('id')->get() as $move) {
            $this->move($move->stock, 'back', -$move->amount, $by, $undo->key, words: 'The treatment was taken back', patientId: $move->patient_id, treatmentId: $old->id);
        }
    }

    /**
     * Given on a prescription, after the second look.
     *
     * @return list<string> The batches
     */
    public function given(ShelfGive $give, string $patientId, StaffMember $by): array
    {
        $batches = [];

        foreach ($give->picks as $pick) {
            $stock = ShelfStock::query()->with('item')->findOrFail($pick['stock']);
            $pick['amount'] > $stock->count && throw new Refusal('Somebody else took from this batch. Prepare it again.');
            $move = $this->move($stock, 'given', -$pick['amount'], $by, $give->id, patientId: $patientId, prescriptionId: $give->prescription_id);
            $stock->item->book && $give->prepared_by !== $by->id && ShelfName::create(['move_id' => $move->id, 'staff_member_id' => $give->prepared_by]);
            $batches[] = $stock->batch;
        }

        return $batches;
    }

    public function waste(ShelfStock $stock, int $amount, string $why, string $words, string $key, StaffMember $by): void
    {
        $this->oneByOne();

        if ($this->wasHere($key)) {
            return;
        }

        $stock = $this->fresh($stock, $by);
        $amount > $stock->count && throw ValidationException::withMessages(['amount' => "Only {$stock->count} are here."]);
        // The law wants a witness from outside when these are destroyed.
        $stock->item->book && mb_strlen($words) < 5 && throw ValidationException::withMessages(['words' => 'Write who was there when it was destroyed: name and position. For schedule 5 and 6 the law asks for a pharmacist, an inspector or somebody with permission.']);
        $this->move($stock, 'waste', -$amount, $by, $key, words: implode('. ', array_filter([$this->rules->waste($why), $words])));
        $this->log->centre($by, 'shelf.waste', ['what' => $stock->item->title(), 'number' => (string) $amount]);
    }

    public function bring(ShelfStock $stock, string $place, int $amount, string $key, StaffMember $by): void
    {
        $this->oneByOne();

        if ($this->wasHere($key)) {
            return;
        }

        $stock = $this->fresh($stock, $by);
        $to = $this->place($place);
        $to->id === $stock->place_id && throw ValidationException::withMessages(['place' => 'It is there already. Choose another place.']);
        $amount > $stock->count && throw ValidationException::withMessages(['amount' => "Only {$stock->count} are here."]);
        $there = $this->at($stock->item, $to->id, $stock->batch, $stock->ends_on);
        $this->move($stock, 'out', -$amount, $by, $key, words: $to->name);
        $this->move($there, 'here', $amount, $by, $key, words: $stock->place->name);
    }

    /**
     * Counted by hand, without the number of the computer on the screen. A difference needs a reason.
     *
     * @param  array<string, array{found: ?int, why: string}>  $lines  By stock. Null: not counted
     * @return int How many did not fit
     */
    public function count(array $lines, string $key, StaffMember $by): int
    {
        $this->oneByOne();

        if ($this->wasHere($key)) {
            return 0;
        }

        $errors = [];
        $different = [];

        foreach (ShelfStock::query()->with(['item', 'place'])->whereKey(array_keys($lines))->orderBy('id')->get() as $stock) {
            $this->notOfWard($stock->place);
            ['found' => $found, 'why' => $why] = $lines[$stock->id];

            if ($found === null || $found === $stock->count) {
                continue;
            }

            $stock->item->book && $this->mayBook($by);
            mb_strlen($why) < 3 ? $errors["lines.{$stock->id}"] = "In the book there are {$stock->count}. Count once more, and say why it is different." : $different[] = [$stock, $found, $why];
        }

        $errors === [] || throw ValidationException::withMessages($errors);

        foreach ($different as [$stock, $found, $why]) {
            $before = $stock->count;
            $this->move($stock, 'count', $found - $before, $by, $key, words: $why);
            $this->log->centre($by, $stock->item->book ? 'shelf.book_differs' : 'shelf.counted', ['what' => $stock->item->title(), 'before' => (string) $before, 'now' => (string) $found]);
        }

        return count($different);
    }

    /** The second name in the book: "I have seen it too". Never of the same person. */
    public function second(ShelfMove $move, StaffMember $by): void
    {
        $this->oneByOne();
        $this->mayBook($by);
        $move->item->book && ! in_array($move->kind, ShelfMove::INSIDE, true) || abort(404);
        $this->notOfWard($move->stock->place);
        $move->staff_member_id === $by->id && throw new Refusal('You wrote this line. Somebody else has to look at it.');
        ShelfName::query()->where('move_id', $move->id)->exists() && throw new Refusal('It has a second name already.');
        ShelfName::create(['move_id' => $move->id, 'staff_member_id' => $by->id]);
        $this->log->centre($by, 'shelf.second', ['what' => $move->item->title()]);
    }

    /** One after the other, until this request ends. */
    public function oneByOne(): void
    {
        DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["shelf:{$this->context->requireCentreId()}"]);
    }

    private function wasHere(string $key): bool
    {
        return ShelfMove::query()->where('key', $key)->exists();
    }

    private function mayBook(StaffMember $by): void
    {
        $by->may(Ability::Dispense) || throw new Refusal('Controlled medicines are for the people who give out medicine.');
    }

    private function fresh(ShelfStock $stock, StaffMember $by): ShelfStock
    {
        $stock = ShelfStock::query()->with(['item', 'place'])->findOrFail($stock->id);
        $this->notOfWard($stock->place);
        $stock->item->book && $this->mayBook($by);

        return $stock;
    }

    private function place(string $name): ShelfPlace
    {
        $place = ShelfPlace::query()->whereRaw('lower(name) = lower(?)', [$name])->first() ?? ShelfPlace::create(['name' => $name]);
        $this->notOfWard($place);

        return $place;
    }

    /** What lies on a ward has two names and rules of its own, see WardStock. */
    private function notOfWard(ShelfPlace $place): void
    {
        $place->ward_id === null && ! $place->way || throw new Refusal("\"{$place->name}\" belongs to the wards. Use the page of the cupboards.");
    }

    /** For WardStock too. Whoever calls it holds oneByOne(). */
    public function at(ShelfItem $item, string $placeId, string $batch, ?string $endsOn): ShelfStock
    {
        $stock = ShelfStock::query()->firstOrCreate(['item_id' => $item->id, 'place_id' => $placeId, 'batch_plain' => NoticeDesk::plain($batch)], ['batch' => $batch, 'ends_on' => $endsOn]);
        // An empty place remembers nothing: a typing mistake can be corrected.
        $stock->count === 0 && $stock->update(['batch' => $batch, 'ends_on' => $endsOn]);

        return $stock;
    }

    /** For WardStock too. Whoever calls it holds oneByOne(), and has checked who may. */
    public function move(ShelfStock $stock, string $kind, int $amount, StaffMember $by, string $key, ?string $words = null, ?string $patientId = null, ?string $prescriptionId = null, ?string $treatmentId = null, ?string $orderLineId = null): ShelfMove
    {
        $stock->update(['count' => $stock->count + $amount]);

        return ShelfMove::create([
            'item_id' => $stock->item_id, 'stock_id' => $stock->id, 'kind' => $kind, 'amount' => $amount, 'balance' => (int) ShelfStock::query()->where('item_id', $stock->item_id)->sum('count'), 'words' => $words,
            'patient_id' => $patientId, 'prescription_id' => $prescriptionId, 'treatment_id' => $treatmentId, 'order_line_id' => $orderLineId, 'staff_member_id' => $by->id, 'key' => $key,
        ]);
    }
}
