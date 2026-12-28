<?php

declare(strict_types=1);

namespace App\Http\Controllers\Vendor;

use App\Buying\BranchDesk;
use App\Buying\Order;
use App\Buying\OrderDesk;
use App\Buying\OrderReport;
use App\Buying\Returns;
use App\Country\Country;
use App\Shop\VendorMember;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Orders as the vendor sees them. */
final class OrdersController extends VendorController
{
    public function index(Request $request, OrderReport $orders): Response
    {
        return Inertia::render('vendor/Orders', [...$this->frame($request), ...$orders->vendorPage($this->me($request), $request->boolean('all'))]);
    }

    public function show(Request $request, string $order, OrderReport $orders): Response
    {
        return Inertia::render('vendor/Order', [...$this->frame($request), 'order' => $orders->file($this->order($request, $order), $this->me($request))]);
    }

    public function accept(Request $request, string $order, OrderDesk $desk): RedirectResponse
    {
        $today = now(Country::zone());
        $data = $request->validate(['deliver_by' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$today->toDateString(), 'before:'.$today->copy()->addYear()->toDateString()], 'invoice' => ['nullable', 'string', 'max:40']], ['deliver_by.*' => 'Choose the day when it is there at the latest.', 'invoice.*' => 'Use at most 40 letters.']);

        return $this->step($request, $order, 'You said yes', 'The centre gets a message now.', fn (Order $o, VendorMember $me) => $desk->accept($o, $data['deliver_by'], trim($data['invoice'] ?? '') ?: null, $me));
    }

    /** This branch cannot. Somebody else of the vendor looks at it. */
    public function pass(Request $request, string $order, BranchDesk $branches): RedirectResponse
    {
        $reason = trim($request->validate(['reason' => ['required', 'string', 'max:300', 'regex:/\p{L}/u']], ['reason.*' => 'Type why. Only your company reads it.'])['reason']);
        $this->step($request, $order, '', '', fn (Order $o, VendorMember $me) => $branches->pass($o, $reason, $me));

        return ($this->me($request)->branch_id === null ? to_route('vendor.order', $order) : to_route('vendor.orders'))->with('message', $this->done('Passed on', 'The next branch, or head office, gets a message.'));
    }

    public function hand(Request $request, string $order, BranchDesk $branches): RedirectResponse
    {
        $this->head($request);
        $to = $this->vendor($request)->branches()->findOrFail((string) $request->validate(['branch' => ['required', 'uuid']], ['branch.*' => 'Choose a branch.'])['branch']);

        return $this->step($request, $order, "{$to->name} has it now", 'Its people get a message.', fn (Order $o, VendorMember $me) => $branches->hand($o, $to, $me));
    }

    public function refuse(Request $request, string $order, OrderDesk $desk): RedirectResponse
    {
        $this->head($request);
        $reason = $this->reason($request);

        return $this->step($request, $order, 'You said no', 'The centre reads why.', fn (Order $o, VendorMember $me) => $desk->refuse($o, $reason, $me));
    }

    public function send(Request $request, string $order, OrderDesk $desk): RedirectResponse
    {
        $data = $request->validate(['carrier' => ['nullable', 'string', 'max:160'], 'batches' => ['array', 'max:40'], 'batches.*' => ['nullable', 'string', 'max:60']], ['carrier.*' => 'Use at most 160 letters.', 'batches.*' => 'Use at most 60 letters.']);

        return $this->step($request, $order, 'It is on the way', 'The centre gets a message now.', fn (Order $o, VendorMember $me) => $desk->send($o, trim($data['carrier'] ?? '') ?: null, array_map(fn (?string $b): string => trim($b ?? ''), $data['batches'] ?? []), $me));
    }

    public function money(Request $request, string $order, OrderDesk $desk): RedirectResponse
    {
        // The account belongs to head office. A driver of the branch sees only what is paid at the door.
        abort_unless($this->me($request)->branch_id === null || $this->order($request, $order)->pay_way === 'delivery', 403);
        $there = $request->validate(['there' => ['required', 'boolean']])['there'];

        return $this->step($request, $order, $there ? 'The money is there' : 'The centre looks again', $there ? 'The order is paid.' : 'We told them that you did not find it.', fn (Order $o, VendorMember $me) => $desk->money($o, (bool) $there, $me));
    }

    public function stop(Request $request, string $order, OrderDesk $desk): RedirectResponse
    {
        $this->head($request);
        $reason = $this->reason($request);

        return $this->step($request, $order, 'Cancelled', 'The centre reads why. If it paid already, give the money back now.', fn (Order $o, VendorMember $me) => $desk->stop($o, $reason, $me));
    }

    public function answerReturn(Request $request, string $order, string $return, Returns $returns): RedirectResponse
    {
        $this->head($request);
        $data = $request->validate(['yes' => ['required', 'boolean'], 'words' => ['required', 'string', 'max:300']], ['words.*' => $request->boolean('yes') ? 'Say how it comes back. For example: we collect it on Tuesday.' : 'Say why not. The centre can read it.']);

        return $this->step($request, $order, $data['yes'] ? 'You take it back' : 'You said no', $data['yes'] ? 'When the money or the new goods are out, say it here.' : 'The centre can ask us to decide.', fn (Order $o, VendorMember $me) => $returns->answer($o->returns()->findOrFail($return), (bool) $data['yes'], trim($data['words']), $me));
    }

    public function settle(Request $request, string $order, string $return, Returns $returns): RedirectResponse
    {
        $this->head($request);
        $note = trim($request->validate(['note' => ['nullable', 'string', 'max:40']], ['note.*' => 'Use at most 40 letters.'])['note'] ?? '');

        return $this->step($request, $order, 'Good', 'The centre checks it now.', fn (Order $o, VendorMember $me) => $returns->settle($o->returns()->findOrFail($return), $me, $note ?: null));
    }

    /** Only orders of this vendor exist here, and for a branch only its own. */
    private function order(Request $request, string $id): Order
    {
        return Order::ofVendor($this->vendor($request)->id)->when($this->me($request)->branch_id, fn ($q, string $branch) => $q->where('branch_id', $branch))->with(['vendor', 'lines', 'returns', 'branch'])->findOrFail($id);
    }

    /** @param  Closure(Order, VendorMember): void  $work */
    private function step(Request $request, string $id, string $title, string $text, Closure $work): RedirectResponse
    {
        DB::transaction(fn () => $work($this->order($request, $id), $this->me($request)));

        return to_route('vendor.order', $id)->with('message', $this->done($title, $text));
    }

    private function reason(Request $request): string
    {
        return trim($request->validate(['reason' => ['required', 'string', 'max:300', 'regex:/\p{L}/u']], ['reason.*' => 'Type why. The centre can read it.'])['reason']);
    }
}
