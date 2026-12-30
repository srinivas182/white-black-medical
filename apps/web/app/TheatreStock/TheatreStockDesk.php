<?php

declare(strict_types=1);

namespace App\TheatreStock;

use App\Activity\ActivityLog;
use App\Care\CareBook;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Delivery\Barcode;
use App\FirstHour\Arrival;
use App\Look\Looks;
use App\Monitors\MonitorLink;
use App\Refusal;
use App\Scans\Codes;
use App\Shelf\Pulls;
use App\Shelf\ShelfBook;
use App\Shelf\ShelfItem;
use App\Shelf\ShelfPlace;
use App\Shelf\ShelfStock;
use App\Shop\Product;
use App\Theatre\TheatreCase;
use App\Theatre\TheatreDesk;
use App\Updates\Updates;
use App\Wards\StayItem;
use App\Wards\WardBook;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Things of an operation. Everything stands in the one book of the shelf, so a batch that is called back is found here too.
 *
 * A batch that was called back or has ended stops loudly. If it was used all the same, that is written down with a reason: what is in a body has to be findable.
 */
final readonly class TheatreStockDesk
{
    public const string UPDATE = 'theatre-stock';

    /** Goods that somebody brought for one operation were never on the own shelf. */
    public const string BROUGHT = 'Brought for an operation';

    public function __construct(private TheatreStockRules $rules, private TheatreDesk $theatre, private WardBook $wards, private ShelfBook $book, private Updates $updates, private Looks $looks, private ActivityLog $log) {}

    public function on(Centre $centre): bool
    {
        return $this->theatre->on($centre) && $this->updates->has(ShelfBook::UPDATE, $centre) && $this->updates->has(self::UPDATE, $centre);
    }

    /**
     * What is this in my hand? Writes nothing.
     *
     * @return array{state: 'good'|'pulled'|'side'|'ended'|'unknown', item: ?string, name: string, unit: string, batch: string, ends: ?string, serial: string, stock: ?string, left: int, code: ?string}
     */
    public function look(string $raw, Centre $centre, ?string $side = null): array
    {
        $code = Codes::read($raw);
        $item = $code->kind === 'box' ? ShelfItem::query()->where('code', $code->code)->orderBy('off')->orderBy('id')->first() : null;
        $serial = mb_substr($code->kind === 'box' ? (string) Barcode::read($raw)->serial : '', 0, 40);

        if ($item === null) {
            return ['state' => 'unknown', 'item' => null, 'name' => '', 'unit' => 'pieces', 'batch' => (string) $code->batch, 'ends' => $code->endsOn, 'serial' => $serial, 'stock' => null, 'left' => 0, 'code' => $code->kind === 'box' ? $code->code : null];
        }

        $lies = $this->shelf()->where('item_id', $item->id)->get();
        $stock = $code->batch === null ? ($lies->count() === 1 ? $lies->first() : null) : $lies->first(fn (ShelfStock $s): bool => mb_strtolower($s->batch) === mb_strtolower($code->batch));
        $batch = $code->batch ?? $stock->batch ?? '';
        $ends = $stock->ends_on ?? $code->endsOn;

        return ['state' => $this->stop($item, $batch, $ends, $centre, $side) ?? 'good', 'item' => $item->id, 'name' => $item->title(), 'unit' => $item->unit, 'batch' => $batch, 'ends' => $ends, 'serial' => $serial, 'stock' => $stock?->id, 'left' => $stock->count ?? 0, 'code' => $code->code];
    }

    /**
     * @param  ?string  $side  Of the operation
     * @return 'pulled'|'side'|'ended'|null
     */
    public function stop(ShelfItem $item, string $batch, ?string $ends, Centre $centre, ?string $side = null): ?string
    {
        return match (true) {
            Pulls::isPulled($item, $batch) => 'pulled',
            $item->side !== null && in_array($side, ['left', 'right'], true) && $item->side !== $side => 'side',
            $ends !== null && $ends < Country::of($centre->country)->today()->toDateString() => 'ended',
            default => null,
        };
    }

    /**
     * @param  array{way: 'stays'|'used'|'opened', amount: int, stock: ?string, item: ?string, name: string, code: ?string, batch: string, ends: ?string, brought: string, serial: string, place: string, over: string, scanned: bool, key: string}  $said  Stock: from the own shelf. Else: somebody brought it
     */
    public function write(string $caseId, array $said, Centre $centre, StaffMember $me): void
    {
        $this->alone(function () use ($caseId, $said, $centre, $me): void {
            if (TheatreUse::query()->where('key', $said['key'])->exists()) {
                return;
            }

            $case = TheatreCase::query()->with(['patient', 'arrival'])->whereNull('off_at')->findOrFail($caseId);
            $stock = $said['stock'] === null ? $this->brought($said, $me) : $this->shelf()->find($said['stock']) ?? throw new Refusal('This does not lie on the shelf any more. Load the page again.');
            $item = $stock->item;
            $item->book && throw new Refusal('This is a controlled medicine. Write it on the page of the cupboards, with a second name.');
            $said['way'] === 'stays' && $stock->batch === '' && $said['serial'] === '' && throw ValidationException::withMessages(['batch' => 'Type the batch or the serial number from the label. Without it nobody can be found later.']);
            $stop = $this->stop($item, $stock->batch, $said['stock'] === null ? $said['ends'] : $stock->ends_on, $centre, $case->side);
            // Not a door that is locked: a wall with a bell. In an emergency the record has to say the truth.
            $stop !== null && mb_strlen($said['over']) < 5 && throw new Refusal("Stop. {$this->rules->stops[$stop]}: {$item->title()}, batch {$stock->batch}. Take another one. If it was used all the same, write why.");
            $patient = $case->file()?->id;

            if ($said['stock'] === null) {
                $this->book->move($stock, 'in', $said['amount'], $me, (string) str()->uuid(), words: "Brought for an operation by {$said['brought']}");
            }

            $said['amount'] > $stock->count && throw new Refusal("Only {$stock->count} of {$item->title()} stand in the book here. Count the shelf, or say who brought it.");
            // Opened and not used: this person never had it, so nobody is called when the batch is called back.
            $move = $this->book->move($stock, 'used', -$said['amount'], $me, $said['key'], patientId: $said['way'] === 'opened' ? null : $patient);
            $use = TheatreUse::create(['key' => $said['key'], 'case_id' => $case->id, 'patient_id' => $patient, 'item_id' => $item->id, 'stock_id' => $stock->id, 'move_id' => $move->id, 'way' => $said['way'], 'amount' => $said['amount'], 'serial' => $said['serial'], 'place' => $said['place'] === '' ? null : $said['place'], 'brought' => $said['stock'] === null ? $said['brought'] : null, 'scanned' => $said['scanned'], 'stop' => $stop, 'over' => $stop === null ? null : $said['over'], 'day' => Country::of($centre->country)->today()->toDateString(), 'made_by' => $me->id]);
            $this->tellVendor($use, $item, $stock, $centre);
            $this->log->centre($me, $stop === null ? 'theatre.used' : 'theatre.used_stopped', ['what' => $item->title(), 'person' => $case->name()], patientId: $patient);
        });
    }

    public function undo(string $caseId, string $id, string $words, Centre $centre, StaffMember $me): void
    {
        $this->alone(function () use ($caseId, $id, $words, $me): void {
            $use = TheatreUse::query()->where('case_id', $caseId)->findOrFail($id);
            $use->undone_at === null || throw new Refusal('A colleague has taken this back already.');
            $stock = ShelfStock::query()->with('item')->findOrFail($use->stock_id);
            $this->book->move($stock, 'back', $use->amount, $me, (string) str()->uuid(), words: $words, patientId: $use->way === 'opened' ? null : $use->patient_id);
            // It was never ours: it goes back to whoever brought it.
            $use->brought === null || $this->book->move($stock, 'out', -$use->amount, $me, (string) str()->uuid(), words: "Back to {$use->brought}");
            $use->update(['undone_by' => $me->id, 'undone_at' => now(), 'undone_words' => $words]);
            UsedGoods::query()->where('use_id', $use->id)->update(['back_at' => now()]);
            $this->log->centre($me, 'theatre.unused', ['what' => $stock->item->title()], patientId: $use->patient_id);
        });
    }

    /** Taken out of the body in this operation. It leaves the list of the patient, and stays readable for the hospital. */
    public function out(string $caseId, string $id, string $words, StaffMember $me): void
    {
        $this->alone(function () use ($caseId, $id, $words, $me): void {
            $case = TheatreCase::query()->with(['patient', 'arrival'])->whereNull('off_at')->findOrFail($caseId);
            $use = $this->carried($case)->firstWhere('id', $id) ?? throw new Refusal('This is not in the body any more, or a colleague has written it already.');
            $use->update(['out_case_id' => $case->id, 'out_by' => $me->id, 'out_at' => now(), 'out_words' => $words]);
            $this->log->centre($me, 'theatre.out', ['what' => ShelfItem::query()->findOrFail($use->item_id)->title(), 'person' => $case->name()], patientId: $case->file()?->id);
        });
    }

    /** @return Collection<int, TheatreUse> What this person carries, as far as this hospital has written it */
    public function carried(TheatreCase $case): Collection
    {
        $file = $case->file();

        if ($file === null) {
            return new Collection;
        }

        $files = CareBook::files($file);

        return TheatreUse::query()->where('way', 'stays')->whereNull('undone_at')->whereNull('out_at')->where('case_id', '<>', $case->id)->whereIn('case_id', TheatreCase::query()->where(fn ($q) => $q->whereIn('patient_id', $files)->orWhereIn('arrival_id', Arrival::query()->whereIn('patient_id', $files)->select('id')))->select('id'))->orderBy('created_at')->orderBy('id')->get()->toBase();
    }

    /** Ordered again, or paid: with the number of the order or the bill. We never move money. */
    public function settle(string $id, string $words, StaffMember $me): void
    {
        $this->alone(function () use ($id, $words, $me): void {
            $use = TheatreUse::query()->whereNotNull('brought')->whereNull('undone_at')->findOrFail($id);
            $use->settled_at === null || throw new Refusal('A colleague has written this already.');
            $use->update(['settled_by' => $me->id, 'settled_at' => now(), 'settled_words' => $words]);
            $this->log->centre($me, 'theatre.settled', ['what' => ShelfItem::query()->findOrFail($use->item_id)->title(), 'number' => $words]);
        });
    }

    /** @param  ?string  $at  Y-m-d H:i by the clock of the hospital. Null: now */
    public function time(string $caseId, string $moment, ?string $at, string $key, Centre $centre, StaffMember $me): void
    {
        $this->alone(function () use ($caseId, $moment, $at, $key, $centre, $me): void {
            if (TheatreTime::query()->where('key', $key)->exists()) {
                return;
            }

            $case = TheatreCase::query()->whereNull('off_at')->findOrFail($caseId);
            $when = $at === null ? now() : Carbon::parse($at, Country::of($centre->country)->timezone)->utc();
            $when->isFuture() && throw new Refusal('This time has not come yet.');
            $when->lt(Carbon::parse($case->day)->subDay()) && throw new Refusal('This is before the day of the operation.');
            $times = self::times($case->id);
            $order = array_keys($this->rules->moments);
            $mine = (int) array_search($moment, $order, true);

            foreach ($times as $other => $t) {
                $theirs = (int) array_search($other, $order, true);
                ($theirs < $mine && $t->gt($when)) || ($theirs > $mine && $t->lt($when)) ? throw new Refusal("That does not fit to \"{$this->rules->moments[$other]}\". Look at both times.") : null;
            }

            TheatreTime::create(['key' => $key, 'case_id' => $case->id, 'moment' => $moment, 'at' => $when, 'made_by' => $me->id]);
            $moment === 'out' && MonitorLink::endAll($case->id, 'out', $me, $when);
        });
    }

    /** @param  ?array{item: string, since: string, till: string, step: int, least: int}  $said  Null: time is not charged */
    public function rule(?array $said, string $key, StaffMember $me): void
    {
        $this->alone(function () use ($said, $key, $me): void {
            if (TheatreTimeRule::query()->where('key', $key)->exists()) {
                return;
            }

            if ($said !== null) {
                $of = StayItem::query()->where('active', true)->find($said['item']) ?? throw new Refusal('This is not sold any more. Load the page again.');
                $of->unit === 'minute' || throw new Refusal('Choose something that is counted by the minute.');
                $order = array_keys($this->rules->moments);
                array_search($said['since'], $order, true) < array_search($said['till'], $order, true) || throw ValidationException::withMessages(['till' => 'The end has to come after the beginning.']);
            }

            TheatreTimeRule::create(['key' => $key, 'stay_item_id' => $said['item'] ?? null, 'since' => $said['since'] ?? null, 'till' => $said['till'] ?? null, 'step' => $said['step'] ?? null, 'least' => $said['least'] ?? null, 'made_by' => $me->id]);
            $this->log->centre($me, 'theatre.time_rule', []);
        });
    }

    /** @return array<string, Carbon> The newest time of each moment */
    public static function times(string $caseId): array
    {
        return TheatreTime::query()->where('case_id', $caseId)->orderBy('id')->get()->mapWithKeys(fn (TheatreTime $t): array => [$t->moment => $t->at])->all();
    }

    /** @return Builder<ShelfStock> What lies on the shelf. Cupboards of a ward have a page of their own */
    public function shelf(): Builder
    {
        return ShelfStock::query()->with(['item', 'place'])->where('count', '>', 0)->whereNotIn('place_id', ShelfPlace::wards());
    }

    /** @param  array{item: ?string, name: string, code: ?string, batch: string, ends: ?string, ...}  $said */
    private function brought(array $said, StaffMember $me): ShelfStock
    {
        $item = $said['item'] === null ? null : ShelfItem::query()->findOrFail($said['item']);

        if ($item === null) {
            // The same words, the same thing. Two lines for one implant would hide half of the patients.
            $item = ShelfItem::query()->whereRaw('lower(name) = lower(?) and strength = ? and unit = ?', [$said['name'], '', 'pieces'])->first()
                ?? $this->book->saveItem(null, ['name' => $said['name'], 'strength' => '', 'unit' => 'pieces', 'schedule' => null, 'book' => false, 'least' => 0, 'code' => $said['code']], $me);
        }

        $place = ShelfPlace::query()->where('name', self::BROUGHT)->first() ?? ShelfPlace::create(['name' => self::BROUGHT]);

        return $this->book->at($item, $place->id, $said['batch'], $said['ends'])->load('item');
    }

    /** Only when the vendor sells it in our store. The vendor reads goods and a day, never for whom. */
    private function tellVendor(TheatreUse $use, ShelfItem $item, ShelfStock $stock, Centre $centre): void
    {
        $product = $item->product_id === null ? null : Product::query()->find($item->product_id);

        $product === null || UsedGoods::create(['use_id' => $use->id, 'for_centre_id' => $centre->id, 'centre_name' => $this->looks->of($centre)->name(), 'vendor_id' => $product->vendor_id, 'product_id' => $product->id, 'name' => $item->title(), 'batch' => $stock->batch, 'serial' => $use->serial, 'amount' => $use->amount, 'day' => $use->day, 'brought' => $use->brought !== null]);
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    private function alone(Closure $work): mixed
    {
        return $this->wards->alone(function () use ($work): mixed {
            $this->book->oneByOne();

            return $work();
        });
    }
}
