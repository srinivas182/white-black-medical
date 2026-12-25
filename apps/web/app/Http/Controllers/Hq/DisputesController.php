<?php

declare(strict_types=1);

namespace App\Http\Controllers\Hq;

use App\Access\HqAbility;
use App\Buying\OrderReport;
use App\Buying\OrderReturn;
use App\Buying\Returns;
use App\Country\Country;
use App\Shop\VendorLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** HQ as the referee between a centre and a vendor. It opens only orders that a centre asked about. */
final class DisputesController extends HqController
{
    public function show(Request $request, string $return, OrderReport $report, VendorLog $log): Response
    {
        $this->allow($request, HqAbility::HandleStore);
        // Asked once, HQ may read it later too: a vendor that does not follow comes back.
        $found = OrderReturn::query()->with(['order.vendor', 'order.lines', 'order.returns'])->where(fn ($q) => $q->where('stage', 'referee')->orWhereNotNull('judged_at'))->findOrFail($return);
        $log->hqOnly($this->me($request), 'order.read', ['number' => (string) $found->order->number]);

        return Inertia::render('hq/Dispute', [...$this->frame($request), 'dispute' => $report->back($found, 'hq', Country::of($found->order->vendor->country)), 'order' => $report->file($found->order, null), 'vendor' => ['id' => $found->order->vendor_id, 'stage' => $found->order->vendor->stage]]);
    }

    public function judge(Request $request, string $return, Returns $returns, VendorLog $log): RedirectResponse
    {
        $this->allow($request, HqAbility::HandleStore);
        $data = $request->validate(['centre' => ['required', 'boolean'], 'words' => ['required', 'string', 'min:10', 'max:500']], ['words.*' => 'Say in one or two sentences why. Both sides read it.']);
        DB::transaction(fn () => $returns->judge(OrderReturn::query()->with('order.vendor')->findOrFail($return), (bool) $data['centre'], trim($data['words']), $this->me($request), $log));

        return to_route('hq.dispute', $return)->with('message', $this->done('Decided', $data['centre'] ? 'The vendor has 3 working days to solve it.' : 'Both sides can read why.'));
    }
}
