<?php

declare(strict_types=1);

namespace App\Http\Controllers\Vendor;

use App\Buying\OrderRules;
use App\Country\Country;
use App\Prices\Money;
use App\Shop\Branch;
use App\Shop\BranchAims;
use App\Shop\Branches;
use App\Shop\BranchReport;
use App\Shop\BranchStock;
use App\Shop\StockBook;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** Branches and their shelves. Somebody of a branch opens only the own one. */
final class BranchesController extends VendorController
{
    public function index(Request $request, BranchReport $branches): Response
    {
        $this->head($request);

        return Inertia::render('vendor/Branches', [...$this->frame($request), ...$branches->overview($this->vendor($request))]);
    }

    public function show(Request $request, string $branch, BranchReport $branches): Response
    {
        return Inertia::render('vendor/Branch', [...$this->frame($request), ...$branches->page($this->branch($request, $branch), $this->me($request))]);
    }

    /** Target and earnings. A branch reads its own, an admin writes. */
    public function aims(Request $request, string $branch, BranchAims $aims): Response
    {
        abort_unless($aims->on($this->vendor($request)), 404);

        return Inertia::render('vendor/BranchAims', [...$this->frame($request), 'mayWrite' => $this->me($request)->isAdmin(), 'page' => $aims->page($this->branch($request, $branch))]);
    }

    public function setAims(Request $request, string $branch, BranchAims $aims): RedirectResponse
    {
        $this->admin($request);
        abort_unless($aims->on($this->vendor($request)), 404);
        $said = $request->validate(['from' => ['required', 'date_format:Y-m'], 'target' => ['required', 'integer', 'between:0,100000'], 'fee' => ['required', 'string', 'max:20']], ['from.*' => 'Choose the month.', 'target.*' => 'Type how many orders in a month. 0 is fine.', 'fee.*' => 'Type an amount for each order. 0 is fine.']);

        try {
            $fee = Money::parse($said['fee']);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['fee' => $e->getMessage()]);
        }

        DB::transaction(fn () => $aims->set($this->branch($request, $branch), "{$said['from']}-01", $fee, (int) $said['target'], $this->me($request)));

        return to_route('vendor.branch.aims', $branch)->with('message', $this->done('Saved', 'The branch sees it now.'));
    }

    public function store(Request $request, Branches $branches): RedirectResponse
    {
        return $this->save($request, null, $branches);
    }

    public function update(Request $request, string $branch, Branches $branches): RedirectResponse
    {
        return $this->save($request, $this->branch($request, $branch), $branches);
    }

    public function turn(Request $request, string $branch, Branches $branches): RedirectResponse
    {
        $this->admin($request);
        $open = (bool) $request->validate(['open' => ['required', 'boolean']])['open'];
        DB::transaction(fn () => $branches->turn($this->branch($request, $branch), $open, $this->me($request)));

        return to_route('vendor.branch', $branch)->with('message', $open ? $this->done('The branch is open', 'It gets orders again.') : $this->done('The branch is closed', 'It gets no orders. What waited there has moved on.'));
    }

    public function hours(Request $request, Branches $branches, OrderRules $rules): RedirectResponse
    {
        $this->admin($request);
        $hours = (int) $request->validate(['hours' => ['required', 'integer', Rule::in($rules->branchHours())]], ['hours.*' => 'Choose how long a branch has.'])['hours'];
        $branches->hours($this->vendor($request), $hours, $this->me($request));

        return to_route('vendor.branches')->with('message', $this->done('Saved', 'It counts for new orders.'));
    }

    public function add(Request $request, string $branch, StockBook $stock): RedirectResponse
    {
        $data = $request->validate(['product' => ['required', 'uuid'], 'batch' => ['nullable', 'string', 'max:60', 'not_regex:/,/'], 'ends_on' => ['nullable', 'date_format:Y-m-d', 'after:'.now(Country::zone())->toDateString()], 'amount' => ['required', 'integer', 'between:1,100000'], 'note' => ['nullable', 'string', 'max:160']],
            ['product.*' => 'Choose the product.', 'batch.*' => 'Type one batch, without a comma.', 'ends_on.*' => 'The end date is on the box. It cannot be in the past.', 'amount.*' => 'Type how many came in.', 'note.*' => 'Use at most 160 letters.']);
        $product = $this->vendor($request)->products()->with('vendor')->findOrFail((string) $data['product']);
        DB::transaction(fn () => $stock->add($this->branch($request, $branch), $product, trim($data['batch'] ?? ''), $data['ends_on'] ?? null, (int) $data['amount'], trim($data['note'] ?? ''), $this->me($request)));

        return to_route('vendor.branch', $branch)->with('message', $this->done('It is on the shelf', "{$data['amount']} more of {$product->name}."));
    }

    public function count(Request $request, string $branch, string $stock, StockBook $book): RedirectResponse
    {
        $data = $request->validate(['found' => ['required', 'integer', 'between:0,100000'], 'why' => ['required', 'string', 'min:3', 'max:160']], ['found.*' => 'Type how many you counted. 0 is fine.', 'why.*' => 'Say why it is different. For example: broken.']);
        DB::transaction(fn () => $book->count($this->stock($request, $branch, $stock), (int) $data['found'], trim($data['why']), $this->me($request)));

        return to_route('vendor.branch', $branch)->with('message', $this->done('Counted', 'The difference is written down with your name.'));
    }

    public function bring(Request $request, string $branch, string $stock, StockBook $book): RedirectResponse
    {
        $data = $request->validate(['to' => ['required', 'uuid'], 'amount' => ['required', 'integer', 'between:1,100000']], ['to.*' => 'Choose the other branch.', 'amount.*' => 'Type how many go there.']);
        $to = $this->vendor($request)->branches()->where('open', true)->findOrFail((string) $data['to']);
        DB::transaction(fn () => $book->bring($this->stock($request, $branch, $stock), $to, (int) $data['amount'], $this->me($request)));

        return to_route('vendor.branch', $branch)->with('message', $this->done('Moved', "It stands in the book of {$to->name} now."));
    }

    private function save(Request $request, ?Branch $branch, Branches $branches): RedirectResponse
    {
        $this->admin($request);
        $data = $request->validate(['name' => ['required', 'string', 'max:80', 'regex:/\p{L}/u'], 'town' => ['required', 'string', 'max:80', 'regex:/\p{L}/u'], 'phone' => ['required', 'string', 'max:30', 'regex:/^[0-9 +()-]{9,30}$/'], 'places' => ['nullable', 'string', 'max:1000']],
            ['name.*' => 'Type a name, for example Durban warehouse.', 'town.*' => 'Type the town.', 'phone.*' => 'Type the phone number of the branch.', 'places.*' => 'This is too long.']);
        $places = array_values(array_unique(array_filter(array_map(fn (string $p): string => mb_substr(trim($p), 0, 60), explode(',', $data['places'] ?? '')), fn (string $p): bool => preg_match('/\p{L}{2,}/u', $p) === 1)));
        $saved = DB::transaction(fn (): Branch => $branches->save($this->vendor($request), $branch, ['name' => trim($data['name']), 'town' => trim($data['town']), 'phone' => trim($data['phone']), 'places' => array_slice($places, 0, 60)], $this->me($request)));

        return to_route('vendor.branch', $saved->id)->with('message', $branch === null ? $this->done('The branch is open', 'Now write down what lies there. Then invite its people under Team.') : $this->done('Saved', 'It counts for new orders.'));
    }

    private function branch(Request $request, string $id): Branch
    {
        $own = $this->me($request)->branch_id;
        abort_unless($own === null || $own === $id, 404);

        return $this->vendor($request)->branches()->with('vendor')->findOrFail($id);
    }

    private function stock(Request $request, string $branch, string $id): BranchStock
    {
        return BranchStock::query()->with(['branch', 'product.vendor'])->where('branch_id', $this->branch($request, $branch)->id)->findOrFail($id);
    }
}
