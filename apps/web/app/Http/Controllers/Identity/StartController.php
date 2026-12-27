<?php

declare(strict_types=1);

namespace App\Http\Controllers\Identity;

use App\Access\RoleBook;
use App\Centres\Workplaces;
use App\Http\Controllers\Controller;
use App\Http\Middleware\EnterCentre;
use App\Http\Middleware\EnterVendor;
use App\Joining\Joining;
use App\Shop\VendorMember;
use App\Watch\CellTalk;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** After sign-in: where do you want to go? Patients go straight to their own page. */
final class StartController extends Controller
{
    public function show(Request $request, RoleBook $roles, Workplaces $workplaces, Joining $joining, CellTalk $cells): Response|RedirectResponse
    {
        $account = $this->account($request);
        $centres = $workplaces->of($account);
        $hq = $account->hqMember;

        $vendors = VendorMember::query()->with('vendor')->where('account_id', $account->id)->oldest()->orderBy('id')->get()->filter(fn (VendorMember $m): bool => $m->mayEnter())
            ->map(fn (VendorMember $m): array => ['id' => $m->vendor_id, 'name' => $m->vendor->name, 'stage' => $m->vendor->stage])->values()->all();
        $ended = $workplaces->ended($account);
        $requests = $joining->of($account);

        $elsewhere = $cells->elsewhere($account);

        if ($elsewhere === [] && $centres === [] && $hq === null && $ended === [] && $requests === [] && $vendors === []) {
            $request->session()->reflash();

            return to_route('me');
        }

        return Inertia::render('Places', ['centres' => $centres, 'hqRole' => $hq !== null ? $roles->title($hq->role) : null, 'ended' => $ended, 'requests' => $requests, 'vendors' => $vendors, 'elsewhere' => $elsewhere]);
    }

    public function chooseVendor(Request $request, string $vendor): RedirectResponse
    {
        EnterVendor::choose($request, $vendor);

        return to_route('vendor.home');
    }

    public function choose(Request $request, string $centre, Workplaces $workplaces): RedirectResponse
    {
        abort_unless(in_array($centre, array_column($workplaces->of($this->account($request)), 'id'), true), 404);
        EnterCentre::choose($request, $centre);

        return to_route('centre.home');
    }
}
