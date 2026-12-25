<?php

declare(strict_types=1);

namespace App\Buying;

use App\Delivery\CrewMember;
use App\Delivery\CrewSteps;
use App\Delivery\DoorCode;
use App\Delivery\Proofs;
use App\Machines\MachineRules;
use App\Refusal;
use App\Shop\Product;
use App\Shop\StockBook;
use App\Shop\VendorMember;
use Illuminate\Support\Carbon;

/** From "we take it back" to the end: who fetches it, in which state it was, and what the vendor found. */
final readonly class ReturnDesk
{
    public function __construct(private OrderTalk $talk, private CrewSteps $steps, private Proofs $proofs, private StockBook $stock, private MachineRules $rules) {}

    public function plan(OrderReturn $return, CrewMember $to, string $day, VendorMember $by): void
    {
        [$return, $order] = $this->toFetch($return);

        if ($to->vendor_id !== $order->vendor_id || $to->status === 'stopped' || ! ($to->does(CrewMember::DRIVER) || $to->does(CrewMember::TECHNICIAN))) {
            throw new Refusal('Choose a driver or a technician of yours.');
        }

        $return->update(['collector_id' => $to->id, 'day' => $day, 'code' => DoorCode::make(), 'code_tries' => 0]);
        $when = Carbon::parse($day)->format('j M Y');
        $this->talk->step($order, $by, 'return_planned', "comes for the goods on {$when}", ['day' => $when]);
        $this->talk->newsToCentre($order, News::GoodsAreFetched);
    }

    /** @param  array{key: string, at: ?string, late: bool, state: string, words: string, name: string}  $said */
    public function take(OrderReturn $return, array $said, bool $rightCode, ?string $jpg, CrewMember $me): void
    {
        $order = Order::query()->with('vendor')->lockForUpdate()->findOrFail($return->order_id);
        $return = OrderReturn::query()->where('collector_id', $me->id)->lockForUpdate()->findOrFail($return->id);
        $at = $this->steps->time($said['at'], $return->created_at);

        if (! $this->steps->first($said['key'], $me, 'return', $return->id, $at, ['late' => $said['late'], 'code' => $rightCode, 'state' => $said['state']])) {
            return;
        }

        $return->taken_at === null || throw new Refusal('Somebody has these goods already.');
        // Broken goods are why it comes back. A photo now ends the question who broke them.
        $jpg === null && $said['state'] !== 'good' && throw new Refusal('Take a photo of it, so nobody has to argue later.');
        $return->update(['taken_at' => $at, 'taken_by' => $me->name, 'given_by' => $said['name'], 'taken_proof' => $rightCode ? 'code' : 'none', 'taken_state' => $said['state'], 'taken_words' => $said['words'] ?: null, 'taken_photo' => $jpg !== null, 'code' => null]);
        $this->talk->step($order, $me, 'return_taken', "has the goods. State: {$this->rules->title('states', $said['state'])}");
        $this->talk->newsToCentre($order, News::GoodsWereFetched);
        $jpg === null || $this->proofs->keepAt(self::photo($return), $jpg);
    }

    /** It came with a courier, or somebody of the centre brought it. */
    public function here(OrderReturn $return, VendorMember $by): void
    {
        [$return, $order] = $this->toFetch($return);
        $return->update(['taken_at' => now(), 'taken_by' => $by->name, 'taken_proof' => 'none', 'collector_id' => null, 'code' => null]);
        $this->talk->step($order, $by, 'return_taken', 'has the goods');
    }

    public function look(OrderReturn $return, string $found, string $words, string $goesTo, VendorMember $by): void
    {
        [$return, $order] = $this->fresh($return, ['agreed', 'settled']);

        if ($return->taken_at === null || $return->looked_at !== null) {
            throw new Refusal($return->taken_at === null ? 'The goods are not here yet.' : 'Somebody has looked at it already.');
        }

        if ($found === 'not_as_said') {
            $return->stage === 'settled' && throw new Refusal('It is solved already. You cannot say no after that.');
            $words === '' && throw new Refusal('Say what you found. The centre reads it, and can ask us to decide.');
        }

        $goesTo === 'shelf' && $this->mayGoToShelf($return, $found);
        $return->update(['looked_at' => now(), 'looked_by' => $by->name, 'looked' => $found, 'looked_words' => $words ?: null, 'goes_to' => $goesTo, ...($found === 'not_as_said' ? ['stage' => 'no', 'answer' => mb_substr("We looked at it: {$words}", 0, 300), 'due_at' => null] : [])]);
        $byHand = $goesTo === 'shelf' ? array_filter($return->lines, fn (array $l): bool => ! $this->stock->cameBack($order, $l['line'], $l['amount'], $by->name)) : [];
        $this->talk->step($order, $by, 'return_looked', $found === 'not_as_said' ? "looked at the goods and says no: {$words}" : 'looked at the goods. It is fine');

        if ($found === 'not_as_said') {
            $this->talk->newsToCentre($order, News::NotTakenBack);
        }

        $byHand === [] || $return->update(['looked_words' => trim("{$words} Count it in by hand: we do not know the batch.")]);
    }

    public static function photo(OrderReturn $return): string
    {
        return "returns/{$return->id}";
    }

    /** Nobody may get goods that somebody opened, that got warm, or that are broken. */
    private function mayGoToShelf(OrderReturn $return, string $found): void
    {
        if ($found !== 'fine' || ! in_array($return->reason, ['unopened', 'wrong'], true) || ! in_array($return->taken_state, [null, 'good'], true)) {
            throw new Refusal('Only goods that were never opened go back on the shelf.');
        }

        $ids = OrderLine::query()->whereKey(array_column($return->lines, 'line'))->pluck('product_id');
        Product::query()->whereKey($ids)->where('cold', true)->exists() && throw new Refusal('Cold goods were out of your hands. Nobody knows how warm they got, so they do not go back on the shelf.');
    }

    /** @return array{OrderReturn, Order} */
    private function toFetch(OrderReturn $return): array
    {
        [$return, $order] = $this->fresh($return, ['agreed']);

        if (! $return->hasGoods() || $return->taken_at !== null) {
            throw new Refusal($return->taken_at === null ? 'There is nothing to fetch for this one.' : 'The goods are here already.');
        }

        return [$return, $order];
    }

    /**
     * @param  list<string>  $stages
     * @return array{OrderReturn, Order}
     */
    private function fresh(OrderReturn $return, array $stages): array
    {
        $order = Order::query()->with('vendor')->lockForUpdate()->findOrFail($return->order_id);
        $return = OrderReturn::query()->lockForUpdate()->findOrFail($return->id);

        return in_array($return->stage, $stages, true) ? [$return, $order] : throw new Refusal('This has moved on. Look at it again.');
    }
}
