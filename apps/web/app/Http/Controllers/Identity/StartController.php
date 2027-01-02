<?php

declare(strict_types=1);

namespace App\Http\Controllers\Identity;

use App\Access\RoleBook;
use App\Agents\Agents;
use App\Ambulances\AmbulancePerson;
use App\Ambulances\AmbulanceRoom;
use App\Ambulances\AmbulanceRules;
use App\Ambulances\AmbulanceService;
use App\Centres\Centre;
use App\Centres\Workplaces;
use App\Demo\DemoPeople;
use App\Demo\SlowRound;
use App\Employers\Employer;
use App\Employers\EmployerDesk;
use App\Employers\EmployerPerson;
use App\Http\Controllers\Controller;
use App\Http\Middleware\EnterAmbulance;
use App\Http\Middleware\EnterCentre;
use App\Http\Middleware\EnterEmployer;
use App\Http\Middleware\EnterPartner;
use App\Http\Middleware\EnterVendor;
use App\Identity\Account;
use App\Identity\TestCode;
use App\Joining\Joining;
use App\Look\Looks;
use App\OwnStart\Beginning;
use App\OwnStart\OwnStartPages;
use App\Partners\PartnerPerson;
use App\Partners\Partners;
use App\Shop\VendorMember;
use App\Tenancy\CentreContext;
use App\Watch\CellTalk;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/** After sign-in: where do you want to go? Patients go straight to their own page. */
final class StartController extends Controller
{
    /** So long may one try to make a fresh place take. */
    private const int ROUND_SECONDS = 45;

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
        $ambulances = AmbulancePerson::query()->where('account_id', $account->id)->oldest()->orderBy('id')->get()->filter(fn (AmbulancePerson $p): bool => $p->mayEnter(app(AmbulanceRules::class)->number('invitationDays')))
            ->map(fn (AmbulancePerson $p): array => ['id' => $p->service_id, 'name' => AmbulanceService::query()->findOrFail($p->service_id)->name])->values()->all();
        $partners = app(Partners::class)->isThere() ? PartnerPerson::query()->with('partner')->where('account_id', $account->id)->oldest('invited_at')->orderBy('id')->get()->filter(fn (PartnerPerson $p): bool => $p->mayEnter())
            ->map(fn (PartnerPerson $p): array => ['id' => $p->partner_id, 'name' => $p->partner->name])->values()->all() : [];
        $agent = app(Agents::class)->of($account) !== null;
        $rides = $this->rides($account);
        $elsewhere = $cells->elsewhere($account);

        if ($elsewhere === [] && $centres === [] && $hq === null && $ended === [] && $requests === [] && $vendors === [] && $employers === [] && $ambulances === [] && $partners === [] && ! $agent && $rides === []) {
            $request->session()->reflash();

            return to_route('me');
        }

        return Inertia::render('Places', ['centres' => $centres, 'hqRole' => $hq !== null ? $roles->title($hq->role) : null, 'ended' => $ended, 'requests' => $requests, 'vendors' => $vendors, 'employers' => $employers, 'ambulances' => $ambulances, 'partners' => $partners, 'agent' => $agent, 'rides' => $rides, 'elsewhere' => $elsewhere, 'rounds' => $this->maySetUpRound($account) ? array_intersect_key(DemoPeople::book()['places'], array_flip(['centre', 'lab', 'hospital', 'shop'])) : null]);
    }

    /**
     * All rows are new, so the database has not counted them yet, and sometimes looks at each one again and again. One question
     * is quick then, but thousands of them are not. So the whole work has a limit, and the message names what took the time.
     *
     * @param  array<string, string>  $ways  How the database may look for rows
     */
    private function within(DemoPeople $people, string $place, bool $robot, array $ways): string
    {
        $began = microtime(true);
        $spent = [];
        $on = true;
        DB::listen(function (QueryExecuted $q) use (&$spent, &$on, $began): void {
            if (! $on) {
                return;
            }

            $spent[$q->sql] = ($spent[$q->sql] ?? 0) + $q->time;

            if (microtime(true) - $began > self::ROUND_SECONDS) {
                $on = false;
                arsort($spent);
                $sql = (string) array_key_first($spent);
                throw new SlowRound(sprintf('%d ms of %d for: %s', $spent[$sql], array_sum($spent), str($sql)->squish()->limit(160)));
            }
        });

        try {
            return DB::transaction(function () use ($people, $place, $robot, $ways): string {
                foreach (['statement_timeout' => '20s', 'lock_timeout' => '15s', ...$ways] as $key => $value) {
                    DB::select('select set_config(?, ?, true)', [$key, $value]);
                }

                return $people->again($place, $robot);
            });
        } finally {
            $on = false;
        }
    }

    /** Only made-up people of a test system: a fresh place to try the stories of the guide again. */
    public function round(Request $request, DemoPeople $people): RedirectResponse
    {
        $account = $this->account($request);
        $this->maySetUpRound($account) || abort(404);
        $place = $request->validate(['place' => ['required', 'in:centre,lab,hospital,shop']])['place'];
        set_time_limit(180);
        $robot = str_starts_with($account->phone, '+27825559');
        $slow = '';

        try {
            $name = $this->within($people, $place, $robot, ['enable_nestloop' => 'off']);
        } catch (QueryException|SlowRound $e) {
            // Nobody waits for ever: we stop it, and it goes another way once.
            $slow = $e instanceof SlowRound ? $e->getMessage() : str($e->getSql())->squish()->limit(160)->toString();
            Log::warning('A fresh place was too slow', ['place' => $place, 'sql' => $slow]);
            $name = $this->within($people, $place, $robot, ['plan_cache_mode' => 'force_custom_plan']);
        }

        return to_route('start')->with('message', ['kind' => 'done', 'title' => "{$name} is ready", 'text' => 'All made-up people of this place work there now. What was in the one before is closed for them.'.($slow === '' ? '' : " It needed a second try ({$slow}).")]);
    }

    private function maySetUpRound(Account $account): bool
    {
        return preg_match('/^\+2782555[09]0\d\d$/', $account->phone) === 1 && app(TestCode::class)->isForApp($account);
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

    /** @return list<array{id: string, centre: string}> Centres that want to ask an ambulance service of this person */
    private function rides(Account $account): array
    {
        $found = [];

        foreach (DB::table('ambulance_doors')->where('account_id', $account->id)->whereNull('service_id')->where('created_at', '>', now()->subDays(app(AmbulanceRules::class)->number('invitationDays')))->oldest()->limit(20)->get() as $door) {
            $name = app(AmbulanceRoom::class)->inside((string) $door->for_centre_id, fn (Centre $centre): string => app(Looks::class)->of($centre)->name());
            is_string($name) && $found[] = ['id' => (string) $door->id, 'centre' => $name];
        }

        return $found;
    }

    /** A whole new page, because only then the browser asks if the place may be shared. */
    public function chooseAmbulance(Request $request, string $service): SymfonyResponse
    {
        EnterAmbulance::choose($request, $service);

        return Inertia::location(route('ambulance.home'));
    }

    public function choosePartner(Request $request, string $partner): RedirectResponse
    {
        EnterPartner::choose($request, $partner);

        return to_route('partner.home');
    }

    public function chooseVendor(Request $request, string $vendor): RedirectResponse
    {
        EnterVendor::choose($request, $vendor);

        return to_route('vendor.home');
    }

    /** Begin alone, or go back to what was begun. */
    public function begin(Request $request, string $number, Beginning $begin): RedirectResponse
    {
        $centre = $begin->begin($this->account($request), (int) $number);
        app(OwnStartPages::class)->practised(Centre::query()->findOrFail($centre), $this->account($request)->id);
        EnterCentre::choose($request, $centre);

        return to_route('centre.begin');
    }

    public function choose(Request $request, string $centre, Workplaces $workplaces): RedirectResponse
    {
        abort_unless(in_array($centre, array_column($workplaces->of($this->account($request)), 'id'), true), 404);
        EnterCentre::choose($request, $centre);

        return to_route('centre.home');
    }
}
