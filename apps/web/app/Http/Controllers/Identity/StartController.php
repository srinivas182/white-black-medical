<?php

declare(strict_types=1);

namespace App\Http\Controllers\Identity;

use App\Access\RoleBook;
use App\Centres\Workplaces;
use App\Http\Controllers\Controller;
use App\Http\Middleware\EnterCentre;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** After sign-in: where do you want to go? Patients go straight to their own page. */
final class StartController extends Controller
{
    public function show(Request $request, RoleBook $roles, Workplaces $workplaces): Response|RedirectResponse
    {
        $account = $this->account($request);
        $centres = $workplaces->of($account);
        $hq = $account->hqMember;

        if ($centres === [] && $hq === null) {
            $request->session()->reflash();

            return to_route('me');
        }

        return Inertia::render('Places', ['centres' => $centres, 'hqRole' => $hq !== null ? $roles->title($hq->role) : null]);
    }

    public function choose(Request $request, string $centre, Workplaces $workplaces): RedirectResponse
    {
        abort_unless(in_array($centre, array_column($workplaces->of($this->account($request)), 'id'), true), 404);
        EnterCentre::choose($request, $centre);

        return to_route('centre.home');
    }
}
