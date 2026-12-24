<?php

declare(strict_types=1);

namespace App\Http\Controllers\Identity;

use App\Access\RoleBook;
use App\Centres\Centre;
use App\Http\Controllers\Controller;
use App\Http\Middleware\EnterCentre;
use App\Identity\Account;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** After sign-in: where do you want to go? Patients go straight to their own page. */
final class StartController extends Controller
{
    public function show(Request $request, RoleBook $roles): Response|RedirectResponse
    {
        $account = $this->account($request);
        $centres = $this->centres($account);
        $hq = $account->hqMember;

        if ($centres->isEmpty() && $hq === null) {
            $request->session()->reflash();

            return to_route('me');
        }

        return Inertia::render('Places', [
            'centres' => $centres->map(fn (Centre $c): array => ['id' => $c->id, 'name' => $c->name, 'package' => $roles->packageTitle($c->package)])->all(),
            'hqRole' => $hq !== null ? $roles->title($hq->role) : null,
        ]);
    }

    public function choose(Request $request, string $centre): RedirectResponse
    {
        abort_unless($this->centres($this->account($request))->contains('id', $centre), 404);
        EnterCentre::choose($request, $centre);

        return to_route('centre.home');
    }

    /** @return Collection<int, Centre> */
    private function centres(Account $account): Collection
    {
        return Centre::query()
            ->whereIn('id', DB::table('workplaces')->where('account_id', $account->id)->select('centre_id'))
            ->where('status', 'active')
            ->orderBy('name')
            ->get();
    }
}
