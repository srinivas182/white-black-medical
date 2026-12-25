<?php

declare(strict_types=1);

namespace App\Delivery;

use App\Buying\News;
use App\Buying\Order;
use App\Buying\OrderDesk;
use App\Buying\OrderTalk;
use App\Country\Country;
use App\Identity\Phone;
use App\Messages\Messenger;
use App\Refusal;
use App\Safety\NoticeDesk;
use App\Tenancy\CentreContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

/** The driver: what is in the van, the way, and the proof at the door. */
final readonly class Route
{
    public function __construct(private DeliveryRules $rules, private Packing $packing, private OrderDesk $orders, private OrderTalk $talk, private Messenger $messenger, private CentreContext $context, private CrewSteps $steps, private Proofs $proofs) {}

    /**
     * What this driver can put into the van: the own ones, and those that nobody has yet.
     *
     * @return Builder<Delivery>
     */
    public static function toLoad(CrewMember $me): Builder
    {
        return Delivery::query()->where(['branch_id' => $me->branch_id, 'stage' => 'packed'])->where(fn ($q) => $q->where('driver_id', $me->id)->orWhereNull('driver_id'))->whereHas('order', fn ($q) => $q->whereIn('stage', ['accepted', 'on_way'])->whereColumn('orders.branch_id', 'deliveries.branch_id'));
    }

    /** The number on the box: BW1024, BW1024/2 or only 1024. */
    public function find(string $label, CrewMember $me): Delivery
    {
        preg_match('/^\s*(?:BW)?\s*(\d{1,12})(?:\s*[\/-]\s*\d+)?\s*$/i', $label, $found);
        $delivery = isset($found[1]) ? Delivery::query()->with(['order.vendor', 'driver'])->where('branch_id', $me->branch_id)->whereHas('order', fn ($q) => $q->where('number', $found[1]))->first() : null;

        return match (true) {
            $delivery === null => throw new Refusal('We do not know this number. It stands on the box, for example BW1024.'),
            $delivery->driver_id !== null && $delivery->driver_id !== $me->id => throw new Refusal("This one belongs to {$delivery->driver?->firstName()}."),
            in_array($delivery->order->stage, Order::ENDED, true) => throw new Refusal('This order was cancelled. Leave it here.'),
            $delivery->stage === 'loaded' => throw new Refusal('This one is in your van already.'),
            $delivery->stage !== 'packed' => throw new Refusal('This one is not packed yet.'),
            default => $delivery,
        };
    }

    public function load(Delivery $delivery, ?float $degrees, CrewMember $me): void
    {
        $this->packing->mustBeCold($delivery, $degrees);
        $last = (int) Delivery::query()->where('driver_id', $me->id)->whereIn('stage', ['loaded', 'on_way'])->max('place');
        $delivery->update(['driver_id' => $me->id, 'stage' => 'loaded', 'day' => $this->today($delivery), 'temp_left' => $degrees, 'place' => $last + 1]);
    }

    public function unload(Delivery $delivery): void
    {
        if ($delivery->stage !== 'loaded') {
            throw new Refusal('This one is not in the van any more.');
        }

        $delivery->update(['stage' => 'packed', 'temp_left' => null, 'place' => 0]);
    }

    /** The centre gets the code now, and only the centre. */
    public function leave(Delivery $delivery, CrewMember $me): void
    {
        $order = $delivery->order;

        if ($order->stage === 'accepted') {
            $batches = $delivery->items()->get()->groupBy('order_line_id')->map(fn ($of): string => $of->pluck('batch')->filter()->unique()->implode(', '))->all();
            $this->orders->send($order, "{$me->firstName()}, own driver", $batches, $me, false);
        } elseif ($order->stage !== 'on_way') {
            throw new Refusal("Order {$order->number} was cancelled. Leave it here.");
        }

        $delivery->update(['stage' => 'on_way', 'left_at' => now(), 'trips' => $delivery->trips + 1, 'code' => DoorCode::make(), 'code_tries' => 0, 'why' => null, 'words' => null, 'ended_at' => null, 'heard_at' => null, 'problem' => null]);
        $this->tellCode($delivery->refresh());
    }

    /** @param  list<string>  $ids */
    public function sort(CrewMember $me, array $ids): void
    {
        foreach (Delivery::query()->where('driver_id', $me->id)->whereIn('stage', ['loaded', 'on_way'])->get() as $stop) {
            $place = array_search($stop->id, $ids, true);
            $place === false || $stop->update(['place' => $place + 1]);
        }
    }

    /**
     * At the door.
     *
     * @param  array{key: string, at: ?string, late: bool, code: string, name: string, given: array<string, int>, faults: array<string, string>, paid: ?string, degrees: ?float, spot: ?array{lat: float, long: float, within: int}, words: string}  $said
     */
    public function handOver(Delivery $delivery, array $said, bool $rightCode, ?string $jpg, CrewMember $me): void
    {
        $delivery = $this->mine($delivery, $me);
        $at = $this->steps->time($said['at'], $delivery->left_at);

        if (! $this->steps->first($said['key'], $me, 'done', $delivery->id, $at, ['late' => $said['late'], 'code' => $rightCode, 'paid' => $said['paid']])) {
            return;
        }

        $this->mustRun($delivery);
        $order = $delivery->order;
        $items = $delivery->items()->with('line')->get();
        $short = false;

        foreach ($items as $item) {
            $given = min($item->amount, max(0, $said['given'][$item->id] ?? $item->amount));
            $fault = $given < $item->amount ? $said['faults'][$item->id] ?? throw new Refusal("Say what is wrong with {$item->line->name}: missing or broken.") : null;
            $item->update(['given' => $given, 'fault' => $fault]);
            $short = $short || $fault !== null;
        }

        if ($items->sum('given') === 0) {
            throw new Refusal('Nothing was handed over. Go back and choose "I could not hand it over".');
        }

        // Without internet the phone cannot know everything. Then it has happened, and a person has to look.
        $problems = [];
        $stop = function (string $online, string $later) use ($said, &$problems): void {
            $said['late'] ? $problems[] = $later : throw new Refusal($online);
        };
        $ended = in_array($order->stage, Order::ENDED, true);
        $ended && $stop('This order was cancelled. Bring it back.', 'Handed over, but the order was cancelled before');
        $items->contains(fn (DeliveryItem $i): bool => NoticeDesk::calledBack($i->line->product_id, $i->batch ?: null)) && $stop('A batch in this box was called back. Do not hand it over. Bring it back.', 'Handed over, but a batch in it was called back');

        if ($delivery->cold && ($said['degrees'] === null || ! $this->rules->isCold($said['degrees']))) {
            $stop($said['degrees'] === null ? 'Read the thermometer in the box and type the number.' : "It has to be {$this->rules->coldWords()} in the box. Do not hand it over. Bring it back.", 'Handed over, but the box was not cold enough');
        }

        if (! $rightCode && $jpg === null) {
            throw new Refusal('Without the code we need a photo of the goods at their place.');
        }

        $said['code'] !== '' && ! $rightCode && $problems[] = 'The code was wrong. The centre has to say yes';
        $toPay = $order->pay_way === 'delivery' ? OrderDesk::toPay($order) : 0;
        $paid = $toPay > 0 ? $said['paid'] : null;

        if ($toPay > 0 && ($paid === null || ($paid === 'later' && ! $short))) {
            throw new Refusal($paid === null ? 'Say how they paid.' : 'They pay when it arrives. If they cannot, bring it back.');
        }

        $delivery->update([
            'stage' => 'done', 'ended_at' => $at, 'heard_at' => now(), 'receiver' => $said['name'], 'proof' => $rightCode ? 'code' : 'wait', 'problem' => $problems === [] ? null : mb_substr(implode('. ', $problems), 0, 300), 'photo' => $jpg !== null,
            'spot' => $said['spot'], 'temp_door' => $said['degrees'], 'paid' => $paid, 'cash_cents' => $paid === 'cash' ? $toPay : 0, 'words' => $said['words'] ?: null, 'code' => null,
        ]);
        in_array($paid, ['cash', 'card'], true) && ! $ended && $this->orders->money($order, true, $me);
        $known = $rightCode || $order->stage === 'received';
        $known && ! $ended && $this->orders->arrived($order, $me);
        $known || $ended || $this->talk->newsToCentre($order, News::HandedOver);
        $problems === [] || $this->talk->toBranch($order, News::DeliveryNeedsYou);
        // Last: when the disk fails, nothing of it stays behind.
        $jpg === null || $this->proofs->keep($delivery, $jpg);
    }

    /** @param  array{key: string, at: ?string, late: bool, why: string, words: string}  $said */
    public function bringBack(Delivery $delivery, array $said, ?string $jpg, CrewMember $me): void
    {
        $delivery = $this->mine($delivery, $me);
        $at = $this->steps->time($said['at'], $delivery->left_at);

        if (! $this->steps->first($said['key'], $me, 'back', $delivery->id, $at, ['late' => $said['late'], 'why' => $said['why']])) {
            return;
        }

        $this->mustRun($delivery);
        $order = $delivery->order;
        $delivery->update(['stage' => 'back', 'ended_at' => $at, 'heard_at' => now(), 'why' => $said['why'], 'words' => $said['words'] ?: null, 'photo' => $jpg !== null, 'code' => null]);
        $why = mb_strtolower($this->rules->title('why', $said['why']));

        if (! in_array($order->stage, [...Order::ENDED, 'received'], true)) {
            $this->talk->step($order, $me, 'not_given', "could not hand it over: {$why}", ['why' => $why]);
            $this->talk->newsToCentre($order, News::NotHandedOver);
        }

        $this->talk->toBranch($order, News::CameBack);
        $jpg === null || $this->proofs->keep($delivery, $jpg);
    }

    /** To whoever ordered, and to the phone that stands on the address. */
    private function tellCode(Delivery $delivery): void
    {
        $order = $delivery->order;
        $phones = $this->talk->buyers($order);

        try {
            $phones[] = (string) Phone::from($order->delivery['phone'], $order->vendor->country);
        } catch (InvalidArgumentException) {
            // No phone that gets messages. The code stands on the page of the order too.
        }

        $this->context->run($order->for_centre_id, function () use ($order, $delivery, $phones): void {
            foreach (array_unique($phones) as $phone) {
                $this->messenger->toStaff('order_code', ['centre' => $order->centre_name, 'number' => (string) $order->number, 'code' => (string) $delivery->code], $phone);
            }
        });
    }

    private function mine(Delivery $delivery, CrewMember $me): Delivery
    {
        // The order first, always: so nobody waits for each other for ever.
        Order::query()->lockForUpdate()->findOrFail($delivery->order_id);

        return Delivery::query()->with(['order.vendor', 'order.returns', 'order.lines'])->where('driver_id', $me->id)->lockForUpdate()->findOrFail($delivery->id);
    }

    private function mustRun(Delivery $delivery): void
    {
        $delivery->stage === 'on_way' || throw new Refusal('This stop is finished already.');
    }

    private function today(Delivery $delivery): string
    {
        return Carbon::now(Country::of($delivery->order->vendor->country)->timezone)->toDateString();
    }
}
