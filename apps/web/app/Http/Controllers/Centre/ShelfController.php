<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Buying\Order;
use App\Buying\OrderLine;
use App\Country\Country;
use App\Delivery\Barcode;
use App\Refusal;
use App\Scripts\Prescription;
use App\Shelf\Dispensary;
use App\Shelf\Pulls;
use App\Shelf\ShelfBook;
use App\Shelf\ShelfGive;
use App\Shelf\ShelfItem;
use App\Shelf\ShelfMove;
use App\Shelf\ShelfPull;
use App\Shelf\ShelfPullPerson;
use App\Shelf\ShelfReport;
use App\Shelf\ShelfRules;
use App\Shelf\ShelfStock;
use App\Updates\Updates;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The own shelf of a centre, giving out medicine, the book, and pulling back a batch. Website and care app. */
final class ShelfController extends CentreController
{
    // Pages

    public function index(Request $request): Response
    {
        return $this->page($request, 'Shelf', Ability::SeeShelf, fn (ShelfReport $r): array => ['board' => $r->board($this->centre($request), $this->me($request))]);
    }

    public function item(Request $request): Response
    {
        return $this->page($request, 'ShelfItem', Ability::SeeShelf, fn (ShelfReport $r): array => ['item' => $r->item(ShelfItem::query()->findOrFail($this->part($request, 'item')), $this->centre($request), $this->me($request)), 'units' => app(ShelfRules::class)->units()]);
    }

    public function goodsIn(Request $request): Response
    {
        return $this->page($request, 'ShelfIn', Ability::KeepShelf, fn (ShelfReport $r): array => ['form' => $r->form($this->centre($request))]);
    }

    public function counting(Request $request): Response
    {
        $place = $request->query('place');

        return $this->page($request, 'ShelfCount', Ability::KeepShelf, fn (ShelfReport $r): array => ['list' => $r->toCount(is_string($place) ? $place : null)]);
    }

    public function dispensary(Request $request): Response
    {
        return $this->page($request, 'Dispensary', Ability::Dispense, fn (ShelfReport $r): array => ['list' => $r->dispensary($this->centre($request), $this->me($request))]);
    }

    public function script(Request $request): Response
    {
        return $this->page($request, 'Dispense', Ability::Dispense, function (ShelfReport $r) use ($request): array {
            $script = Prescription::query()->with(['patient', 'given'])->findOrFail($this->part($request, 'script'));
            app(ActivityLog::class)->centreOnce($this->me($request), 'script.read', ['person' => $script->patient->name()], $script->patient_id);

            return ['script' => $r->script($script, $this->centre($request), $this->me($request))];
        });
    }

    public function label(Request $request): Response
    {
        return $this->page($request, 'MedicineLabel', Ability::Dispense, function (ShelfReport $r) use ($request): array {
            $give = ShelfGive::query()->with('script')->where('state', '!=', 'stopped')->findOrFail($this->part($request, 'give'));
            $doc = $give->script->read();

            return ['give' => $r->give($give->load(['item', 'maker', 'checker']), $this->centre($request), $this->me($request)), 'centre_line' => ['name' => $doc['prescriber']['centre'], 'address' => $doc['prescriber']['address'], 'phone' => $doc['prescriber']['phone']], 'day' => ($give->checked_at ?? now())->copy()->setTimezone(Country::zone())->toDateString()];
        });
    }

    public function register(Request $request): Response
    {
        $data = $request->validate(['item' => ['nullable', 'uuid'], 'month' => ['nullable', 'date_format:Y-m']]);

        return $this->page($request, 'ControlledBook', Ability::Dispense, fn (ShelfReport $r): array => ['book' => $r->book($data['item'] ?? null, $data['month'] ?? null, $this->centre($request))]);
    }

    public function pull(Request $request): Response
    {
        return $this->page($request, 'Pull', Ability::SeeShelf, fn (ShelfReport $r): array => ['pull' => $r->pull(ShelfPull::query()->with(['item', 'starter'])->findOrFail($this->part($request, 'pull')), $this->centre($request), $this->me($request))]);
    }

    // Steps

    /** What stands in a barcode. A scanner types it into the page. */
    public function scan(Request $request): JsonResponse
    {
        $this->open($request, Ability::KeepShelf);
        $code = Barcode::read((string) $request->validate(['code' => ['required', 'string', 'max:200']])['code']);

        return response()->json(['item' => $code->product === null ? null : ShelfItem::query()->where('code', $code->product)->value('id'), 'code' => $code->product, 'batch' => $code->batchOrTyped(), 'ends' => $code->endsOn]);
    }

    public function put(Request $request): RedirectResponse
    {
        $this->open($request, Ability::KeepShelf);
        $data = $request->validate([
            'key' => ['required', 'uuid'], 'item' => ['nullable', 'uuid'], 'line' => ['nullable', 'uuid'], 'place' => ['required', 'string', 'max:60'], 'batch' => ['nullable', 'string', 'max:40'], 'ends' => ['nullable', 'date_format:Y-m-d', 'before:2100-01-01'],
            'amount' => ['required', 'integer', 'min:1', 'max:'.app(ShelfRules::class)->number('most')], 'from' => ['required_without:line', 'nullable', 'string', 'min:2', 'max:200'], ...($request->filled('item') ? [] : $this->itemRules()),
        ], ['place.*' => 'Say where it lies, for example: cupboard 1.', 'amount.*' => 'Type how many, as you count them on the shelf.', 'from.*' => 'Write from whom it came, with the address for controlled medicines.', 'ends.*' => 'Type the end date from the box.', 'batch.*' => 'Use at most 40 letters.', ...self::ITEM_WORDS]);
        $line = isset($data['line']) ? $this->orderLine($request, (string) $data['line']) : null;
        $book = app(ShelfBook::class);
        $item = isset($data['item']) ? ShelfItem::query()->findOrFail((string) $data['item']) : $book->saveItem(null, [...$this->said($data), 'product_id' => $line?->product_id], $this->me($request));

        // The next order of the same thing finds its place by itself.
        $line !== null && $item->product_id === null && $item->update(['product_id' => $line->product_id]);
        $book->put($item, str($data['place'])->squish()->toString(), str($data['batch'] ?? '')->squish()->toString(), $data['ends'] ?? null, (int) $data['amount'], $line === null ? str((string) ($data['from'] ?? ''))->squish()->toString() : "{$line->getAttribute('vendor')}, order {$line->getAttribute('number')}", $line?->id, $data['key'], Country::of($this->centre($request)->country), $this->me($request));

        return to_route('centre.shelf.in')->with('message', $this->done('On the shelf', $item->book ? 'It stands in the book. Somebody else has to put the second name to it.' : "{$data['amount']} {$item->unit} of {$item->title()}. Scan the next box."));
    }

    public function skip(Request $request): RedirectResponse
    {
        $this->open($request, Ability::KeepShelf);
        $line = $this->orderLine($request, $this->part($request, 'line'));
        DB::table('shelf_skips')->insertOrIgnore(['centre_id' => $this->centre($request)->id, 'order_line_id' => $line->id, 'created_at' => now()]);

        return to_route('centre.shelf.in')->with('message', $this->done('Left out', 'It does not go on the shelf. The order stays as it is.'));
    }

    public function saveItem(Request $request): RedirectResponse
    {
        $this->open($request, Ability::KeepShelf);
        $item = ShelfItem::query()->findOrFail($this->part($request, 'item'));
        $data = $request->validate([...$this->itemRules(), 'off' => ['boolean'], 'side' => ['nullable', Rule::in(['left', 'right'])]], self::ITEM_WORDS);
        app(ShelfBook::class)->saveItem($item, [...$this->said($data), 'off' => $request->boolean('off'), ...($request->has('side') ? ['side' => $data['side'] ?? null] : [])], $this->me($request));

        return to_route('centre.shelf.item', $item->id)->with('message', $this->done('Saved', 'Old lines stay as they were.'));
    }

    public function waste(Request $request): RedirectResponse
    {
        $this->open($request, Ability::KeepShelf);
        $data = $request->validate(['key' => ['required', 'uuid'], 'amount' => ['required', 'integer', 'min:1'], 'why' => ['required', Rule::in(app(ShelfRules::class)->wasteKeys())], 'words' => ['nullable', 'required_if:why,other', 'string', 'max:300']], ['amount.*' => 'Type how many.', 'why.*' => 'Choose why.', 'words.*' => 'Say in a few words why.']);
        $stock = $this->stock($request);
        app(ShelfBook::class)->waste($stock, (int) $data['amount'], $data['why'], str($data['words'] ?? '')->squish()->toString(), $data['key'], $this->me($request));

        return to_route('centre.shelf.item', $stock->item_id)->with('message', $this->done('Written down', 'Put it in the box for medicine waste, never in the bin or the toilet.'));
    }

    public function bring(Request $request): RedirectResponse
    {
        $this->open($request, Ability::KeepShelf);
        $data = $request->validate(['key' => ['required', 'uuid'], 'amount' => ['required', 'integer', 'min:1'], 'place' => ['required', 'string', 'max:60']], ['amount.*' => 'Type how many.', 'place.*' => 'Say where it goes.']);
        $stock = $this->stock($request);
        app(ShelfBook::class)->bring($stock, str($data['place'])->squish()->toString(), (int) $data['amount'], $data['key'], $this->me($request));

        return to_route('centre.shelf.item', $stock->item_id)->with('message', $this->done('Moved', 'The number in the centre stays the same.'));
    }

    public function count(Request $request): RedirectResponse
    {
        $this->open($request, Ability::KeepShelf);
        $data = $request->validate(['key' => ['required', 'uuid'], 'place' => ['required', 'string', 'max:60'], 'lines' => ['required', 'array', 'max:500'], 'lines.*.found' => ['nullable', 'integer', 'min:0', 'max:'.app(ShelfRules::class)->number('most')], 'lines.*.why' => ['nullable', 'string', 'max:200']], ['lines.*.found.*' => 'Type a number.', 'lines.*' => 'Type what you count.']);
        $lines = [];

        foreach ($data['lines'] as $id => $l) {
            str()->isUuid((string) $id) && isset($l['found']) && $lines[(string) $id] = ['found' => (int) $l['found'], 'why' => str($l['why'] ?? '')->squish()->toString()];
        }

        $lines === [] && throw new Refusal('Nothing is counted yet. Type at least one number.');
        $different = app(ShelfBook::class)->count($lines, $data['key'], $this->me($request));

        return to_route('centre.shelf')->with('message', $this->done(count($lines).' counted', $different === 0 ? 'All of it fits.' : "{$different} did not fit. The reasons are written down."));
    }

    public function second(Request $request): RedirectResponse
    {
        $this->name($request);

        return back()->with('message', $this->done('Your name is in the book', 'As the second one, with the time.'));
    }

    public function prepare(Request $request): RedirectResponse
    {
        $this->open($request, Ability::Dispense);
        $script = $this->part($request, 'script');
        $data = $request->validate(['key' => ['required', 'uuid'], 'line' => ['required', 'integer', 'min:0', 'max:20'], 'item' => ['required', 'uuid'], 'amount' => ['required', 'integer', 'min:1'], 'same' => ['boolean'], 'paper' => ['boolean'], 'early' => ['nullable', 'string', 'max:200']], ['item.*' => 'Choose what you take from the shelf.', 'amount.*' => 'Type how many you give.']);
        app(Dispensary::class)->prepare($script, (int) $data['line'], ShelfItem::query()->findOrFail((string) $data['item']), (int) $data['amount'], $request->boolean('same'), $request->boolean('paper'), $data['key'], $this->centre($request), $this->me($request), str($data['early'] ?? '')->squish()->toString());

        return to_route('centre.dispense', $script)->with('message', $this->done('Prepared', 'Take the batches that stand here. Then somebody looks again and hands it out.'));
    }

    public function handOut(Request $request): RedirectResponse
    {
        $give = $this->hands($request);

        return to_route('centre.dispense', $give->prescription_id)->with('message', $this->done('Handed out', 'It is off the shelf, and a pharmacy sees what is left. Print the label if you have not.'));
    }

    public function stopGive(Request $request): RedirectResponse
    {
        $give = $this->stopped($request);

        return to_route('centre.dispense', $give->prescription_id)->with('message', $this->done('Stopped', 'Put it back where it was. Nothing was taken off the shelf.'));
    }

    public function startPull(Request $request): RedirectResponse
    {
        $this->open($request, Ability::KeepShelf);
        $data = $request->validate(['item' => ['required', 'uuid'], 'batch' => ['nullable', 'required_unless:all,true,1', 'string', 'max:40'], 'all' => ['boolean'], 'why' => ['required', 'string', 'min:5', 'max:300']], ['item.*' => 'Choose what it is about.', 'batch.*' => 'Type the batch number, or choose all batches.', 'why.*' => 'Say in a few words why.']);
        $pull = app(Pulls::class)->start(ShelfItem::query()->findOrFail((string) $data['item']), $request->boolean('all') ? null : str((string) $data['batch'])->squish()->toString(), str($data['why'])->squish()->toString(), $this->me($request), $this->centre($request));

        return to_route('centre.pull', $pull->id)->with('message', $this->done('Nobody can give it any more', 'Now look who got it, and tell them.'));
    }

    public function tell(Request $request): RedirectResponse
    {
        $told = $this->tells($request);

        return to_route('centre.pull', $this->part($request, 'pull'))->with('message', $this->done("{$told} ".($told === 1 ? 'message is' : 'messages are').' on the way', 'It only says: please call us. Who has no phone stands first on the list.'));
    }

    public function reached(Request $request): RedirectResponse
    {
        $this->spoke($request);

        return to_route('centre.pull', $this->part($request, 'pull'))->with('message', $this->done('Written down', 'With your name and the time.'));
    }

    // The care app

    public function boardInApp(Request $request): JsonResponse
    {
        $this->open($request, Ability::SeeShelf);

        return response()->json(['board' => app(ShelfReport::class)->board($this->centre($request), $this->me($request)), 'licence' => Dispensary::licence($this->me($request), $this->centre($request)) !== null]);
    }

    public function secondInApp(Request $request): JsonResponse
    {
        $this->name($request);

        return $this->boardInApp($request);
    }

    public function handOutInApp(Request $request): JsonResponse
    {
        $this->hands($request);

        return $this->boardInApp($request);
    }

    public function stopGiveInApp(Request $request): JsonResponse
    {
        $this->stopped($request);

        return $this->boardInApp($request);
    }

    public function pullInApp(Request $request): JsonResponse
    {
        $this->open($request, Ability::SeeShelf);

        return response()->json(['pull' => app(ShelfReport::class)->pull(ShelfPull::query()->with(['item', 'starter'])->findOrFail($this->part($request, 'pull')), $this->centre($request), $this->me($request))]);
    }

    public function tellInApp(Request $request): JsonResponse
    {
        $this->tells($request);

        return $this->pullInApp($request);
    }

    public function reachedInApp(Request $request): JsonResponse
    {
        $this->spoke($request);

        return $this->pullInApp($request);
    }

    private const array ITEM_WORDS = ['name.*' => 'Type the name as it stands on the box.', 'strength.*' => 'Use at most 60 letters.', 'unit.*' => 'Choose how you count it.', 'schedule.*' => 'Choose the schedule from the box.', 'least.*' => 'Type a number, or 0.', 'code.*' => 'The number under the bars has 14 figures.'];

    /** @return array<string, list<mixed>> */
    private function itemRules(): array
    {
        return ['name' => ['required', 'string', 'min:2', 'max:120'], 'strength' => ['nullable', 'string', 'max:60'], 'unit' => ['required', Rule::in(app(ShelfRules::class)->units())], 'schedule' => ['nullable', Rule::in(['0', '1', '2', '3', '4', '5', '6'])], 'book' => ['boolean'], 'least' => ['nullable', 'integer', 'min:0', 'max:100000'], 'code' => ['nullable', 'string', 'regex:/^\d{14}$/']];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{name: string, strength: string, unit: string, schedule: ?string, book: bool, least: int, code: ?string}
     */
    private function said(array $data): array
    {
        $text = fn (string $k): string => str(is_scalar($data[$k] ?? null) ? (string) $data[$k] : '')->squish()->toString();

        return ['name' => $text('name'), 'strength' => $text('strength'), 'unit' => $text('unit'), 'schedule' => $text('schedule') === '' ? null : $text('schedule'), 'book' => (bool) ($data['book'] ?? false), 'least' => (int) $text('least'), 'code' => $text('code') ?: null];
    }

    /** A line of an order of this centre that has arrived. */
    private function orderLine(Request $request, string $id): OrderLine
    {
        return OrderLine::query()->join('orders', 'orders.id', '=', 'order_lines.order_id')->join('vendors', 'vendors.id', '=', 'orders.vendor_id')->whereIn('orders.id', Order::ofCentre($this->centre($request)->id)->where('stage', 'received')->select('id'))->where('order_lines.id', $id)->firstOrFail(['order_lines.*', 'orders.number', 'vendors.name as vendor']);
    }

    private function name(Request $request): void
    {
        $this->open($request, Ability::Dispense);
        app(ShelfBook::class)->second(ShelfMove::query()->with('item')->findOrFail((int) $this->part($request, 'move')), $this->me($request));
    }

    private function hands(Request $request): ShelfGive
    {
        $this->open($request, Ability::Dispense);
        $data = $request->validate(['looked' => ['accepted'], 'alone' => ['nullable', 'string', 'max:200']], ['looked.*' => 'Look again at each point, and tick it.']);
        $give = ShelfGive::query()->findOrFail($this->part($request, 'give'));
        app(Dispensary::class)->handOut($give, str($data['alone'] ?? '')->squish()->toString(), $this->centre($request), $this->me($request));

        return $give;
    }

    private function stopped(Request $request): ShelfGive
    {
        $this->open($request, Ability::Dispense);
        $give = ShelfGive::query()->findOrFail($this->part($request, 'give'));
        app(Dispensary::class)->stop($give);

        return $give;
    }

    private function tells(Request $request): int
    {
        $this->people($request);

        return app(Pulls::class)->tell(ShelfPull::query()->findOrFail($this->part($request, 'pull')), $this->centre($request), $this->me($request));
    }

    private function spoke(Request $request): void
    {
        $this->people($request);
        $note = $request->validate(['note' => ['nullable', 'string', 'max:300']], ['note.*' => 'Use at most 300 letters.'])['note'] ?? '';
        app(Pulls::class)->reached(ShelfPullPerson::query()->where('pull_id', $this->part($request, 'pull'))->findOrFail($this->part($request, 'person')), str((string) $note)->squish()->toString(), $this->me($request));
    }

    /** Names of patients are for people who give care or medicine. */
    private function people(Request $request): void
    {
        $this->open($request, Ability::SeeShelf);
        abort_unless(app(ShelfReport::class)->seesPeople($this->me($request)), 403);
    }

    private function stock(Request $request): ShelfStock
    {
        return ShelfStock::query()->findOrFail($this->part($request, 'stock'));
    }

    /** @param  callable(ShelfReport): array<string, mixed>  $props */
    private function page(Request $request, string $name, Ability $ability, callable $props): Response
    {
        $this->open($request, $ability);

        return Inertia::render("centre/{$name}", [...$this->frame($request), ...$props(app(ShelfReport::class))]);
    }

    private function open(Request $request, Ability $ability): void
    {
        $this->allow($request, $ability);
        abort_unless(app(Updates::class)->has(ShelfBook::UPDATE, $this->centre($request)), 404);
    }

    private function part(Request $request, string $name): string
    {
        $part = $request->route($name);

        return is_string($part) ? $part : abort(404);
    }
}
