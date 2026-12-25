<?php

declare(strict_types=1);

namespace App\Http\Controllers\Hq;

use App\Access\HqAbility;
use App\Buying\LateDesk;
use App\Buying\LateReport;
use App\Buying\Order;
use App\Buying\OrderRules;
use App\Shop\Vendor;
use App\Shop\VendorLog;
use App\Shop\Vendors;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** The order and delivery manager of HQ. Only late orders, without address and contact. Opening one is written down. */
final class LateOrdersController extends HqController
{
    public function index(Request $request, LateReport $report): Response
    {
        $this->allow($request, HqAbility::MoveOrders);

        return Inertia::render('hq/Late', [...$this->frame($request), ...$report->page()]);
    }

    public function show(Request $request, string $order, LateReport $report, VendorLog $log, Vendors $vendors): Response
    {
        $this->allow($request, HqAbility::MoveOrders);
        $found = $this->order($order);
        $vendors->notOwn($found->vendor, $this->me($request));
        $log->hqOnly($this->me($request), 'order.read', ['number' => (string) $found->number]);

        return Inertia::render('hq/LateOrder', [...$this->frame($request), ...$report->file($found)]);
    }

    public function note(Request $request, string $order, LateDesk $desk): RedirectResponse
    {
        $this->allow($request, HqAbility::MoveOrders);
        $words = trim($request->validate(['words' => ['required', 'string', 'min:5', 'max:500']], ['words.*' => 'Say what you found out. Both sides read it.'])['words']);
        DB::transaction(fn () => $desk->note($this->order($order), $words, $this->me($request)));

        return $this->to($order, 'Written', 'Both sides get a message.');
    }

    public function branch(Request $request, string $order, LateDesk $desk): RedirectResponse
    {
        $this->allow($request, HqAbility::MoveOrders);
        $id = $request->validate(['branch' => ['required', 'uuid']], ['branch.*' => 'Choose a branch.'])['branch'];
        $found = $this->order($order);
        DB::transaction(fn () => $desk->toBranch($found, $found->vendor->branches()->findOrFail((string) $id), $this->me($request)));

        return $this->to($order, 'The branch has it now', 'It gets a message. The centre hears it too.');
    }

    public function offer(Request $request, string $order, LateDesk $desk, OrderRules $rules): RedirectResponse
    {
        $this->allow($request, HqAbility::MoveOrders);
        $data = $request->validate(['vendor' => ['required', 'uuid'], 'why' => ['required', 'string', 'min:10', 'max:300'], 'lines' => ['required', 'array', 'max:40'], 'lines.*.product' => ['required', 'uuid'], 'lines.*.amount' => ['required', 'integer', 'between:1,'.$rules->number('mostOfOne')]],
            ['vendor.*' => 'Choose a vendor.', 'why.*' => 'Say in one or two sentences why this fits. The centre reads it.', 'lines.*.product.*' => 'Choose a product.', 'lines.*.amount.*' => 'Type how many.', 'lines.*' => 'Choose something for each line.']);
        DB::transaction(fn () => $desk->offer($this->order($order), Vendor::query()->findOrFail((string) $data['vendor']), array_map(fn (array $l): array => ['product' => $l['product'], 'amount' => (int) $l['amount']], $data['lines']), trim($data['why']), $this->me($request)));

        return $this->to($order, 'The centre has the offer', 'It has 2 working days to say yes or no. Nothing moves before that.');
    }

    private function order(string $id): Order
    {
        $order = Order::query()->with(['vendor', 'lines', 'returns', 'branch', 'offers.vendor'])->findOrFail($id);
        // HQ opens what is late, or what it has worked on.
        abort_unless(app(LateDesk::class)->isLate($order) || $order->offers->isNotEmpty() || DB::table('order_events')->where(['order_id' => $order->id, 'side' => 'hq'])->exists(), 404);

        return $order;
    }

    private function to(string $order, string $title, string $text): RedirectResponse
    {
        return to_route('hq.late.order', $order)->with('message', $this->done($title, $text));
    }
}
