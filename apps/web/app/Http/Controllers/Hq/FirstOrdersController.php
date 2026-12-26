<?php

declare(strict_types=1);

namespace App\Http\Controllers\Hq;

use App\Access\HqAbility;
use App\Packages\VendorPlan;
use App\Shop\FirstOrders;
use App\Shop\Vendor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The start of the store: how the first vendors do, and the order that is tried before centres buy. */
final class FirstOrdersController extends HqController
{
    public function index(Request $request, FirstOrders $first): Response
    {
        $me = $this->me($request);
        abort_unless($me->may(HqAbility::HandleStore) || $me->may(HqAbility::MoveOrders), 403);

        return Inertia::render('hq/FirstOrders', [...$this->frame($request), 'page' => $first->page($me->may(HqAbility::HandleStore), mb_substr($request->string('find')->squish()->toString(), 0, 80))]);
    }

    public function trial(Request $request, string $vendor, FirstOrders $first, VendorPlan $plan): RedirectResponse
    {
        $this->allow($request, HqAbility::HandleStore);
        $data = $request->validate(['step' => ['required', Rule::in(array_column($plan->trial, 'key'))], 'ok' => ['required', 'boolean'], 'words' => ['required', 'string', 'min:3', 'max:300'], 'key' => ['required', 'uuid']], ['ok.*' => 'Did it work?', 'words.*' => 'Say in a few words what you saw.']);
        $first->tried(Vendor::query()->where('stage', 'active')->findOrFail($vendor), $data['step'], (bool) $data['ok'], trim($data['words']), $data['key'], $this->me($request));

        return to_route('hq.first-orders')->with('message', $data['ok'] ? $this->done('Written down', 'This step works.') : $this->done('Written down', 'Repair it, then try this step again.'));
    }
}
