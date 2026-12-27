<?php

declare(strict_types=1);

namespace App\Http\Controllers\Identity;

use App\Access\RoleBook;
use App\Centres\Centre;
use App\Centres\Workplaces;
use App\Employers\Employer;
use App\Employers\EmployerDesk;
use App\Employers\EmployerPerson;
use App\Http\Controllers\Controller;
use App\Http\Middleware\EnterCentre;
use App\Http\Middleware\EnterEmployer;
use App\Http\Middleware\EnterVendor;
use App\Identity\Account;
use App\Joining\Joining;
use App\Look\Looks;
use App\Shop\VendorMember;
use App\Tenancy\CentreContext;
use App\Watch\CellTalk;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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

        $employers = $this->employers($account);
        $elsewhere = $cells->elsewhere($account);

        if ($elsewhere === [] && $centres === [] && $hq === null && $ended === [] && $requests === [] && $vendors === [] && $employers === []) {
            $request->session()->reflash();

            return to_route('me');
        }

        return Inertia::render('Places', ['centres' => $centres, 'hqRole' => $hq !== null ? $roles->title($hq->role) : null, 'ended' => $ended, 'requests' => $requests, 'vendors' => $vendors, 'employers' => $employers, 'elsewhere' => $elsewhere]);
    }

    public function chooseEmployer(Request $request, string $employer): RedirectResponse
    {
        EnterEmployer::choose($request, $employer);

        return to_route('employer.home');
    }

    /** @return list<array{id: string, name: string, centre: string}> The names stand inside each centre, and nowhere else */
    private function employers(Account $account): array
    {
        $found = [];

        foreach (DB::table('employer_doors')->where('account_id', $account->id)->oldest()->limit(50)->get() as $door) {
            $centre = Centre::query()->where(['cell' => config()->string('platform.cell'), 'status' => 'active'])->find((string) $door->for_centre_id);
            $row = $centre === null ? null : app(CentreContext::class)->run($centre->id, function () use ($centre, $door, $account): ?array {
                $employer = Employer::query()->find((string) $door->employer_id);
                $person = EmployerPerson::query()->where(['employer_id' => $door->employer_id, 'account_id' => $account->id])->first();
                $desk = app(EmployerDesk::class);

                return $employer !== null && $person !== null && $desk->on($centre) && $desk->mayEnter($person) && $employer->now($desk->today($centre)) === 'on' ? ['id' => $employer->id, 'name' => $employer->name, 'centre' => app(Looks::class)->of($centre)->name()] : null;
            });
            $row === null || $found[] = $row;
        }

        return $found;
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
