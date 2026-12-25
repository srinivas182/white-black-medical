<?php

declare(strict_types=1);

namespace App\Centres;

use App\Access\Ability;
use App\Access\RoleBook;
use App\Activity\ActivityReport;
use App\Bills\BillSettings;
use App\Country\Country;
use App\Diary\Visit;
use App\Look\Looks;
use App\Patients\Patient;
use App\Prices\ServicePrice;
use App\Support\SupportLook;
use App\Support\SupportLooks;

/** The numbers of My day, for website and app. */
final readonly class CentreHome
{
    public function __construct(private RoleBook $roles, private ActivityReport $report, private Looks $looks) {}

    /** @return array{centre: array<string, string>, look: array{colour: ?string, logo: ?string}, support: ?array<string, mixed>, me: array{id: string, name: string, roles: list<string>}, can: array<string, bool>} */
    public function frame(Centre $centre, StaffMember $me): array
    {
        $look = $this->looks->of($centre);

        return [
            'look' => $look->front(),
            'centre' => ['name' => $look->name(), 'package' => $this->roles->packageTitle($centre->package)],
            'support' => ($look = SupportLooks::current($centre->id)) === null || ($look->state === 'asked' && ! $me->may(Ability::LetHqIn)) ? null : ['id' => $look->id, 'who' => $look->hq_name, 'state' => $look->state, 'areas' => array_values(array_intersect_key(SupportLook::AREAS, array_flip($look->areas))), 'until' => $look->ends_at?->copy()->setTimezone('Africa/Johannesburg')->format('j M, H:i'), 'mayStop' => $me->may(Ability::LetHqIn)],
            'me' => ['id' => $me->id, 'name' => $me->name, 'roles' => array_map($this->roles->title(...), $me->roles)],
            'can' => ['team' => $me->may(Ability::ManageTeam), 'activity' => $me->may(Ability::SeeActivity), 'patients' => $me->may(Ability::SeePatients), 'register' => $me->may(Ability::RegisterPatients), 'bills' => $me->may(Ability::SeeBills), 'makeBills' => $me->may(Ability::MakeBills), 'diary' => $me->may(Ability::SeeDiary), 'book' => $me->may(Ability::BookVisits), 'queue' => $me->may(Ability::SeeQueue), 'care' => $me->may(Ability::GiveCare), 'income' => $me->may(Ability::SeeIncome), 'messages' => $me->may(Ability::SeeMessages), 'connect' => $me->may(Ability::ManageConnections), 'package' => $me->may(Ability::AskForPackage), 'store' => $me->may(Ability::SeeStore)],
        ];
    }

    /** @return array<string, mixed> */
    public function numbers(StaffMember $me): array
    {
        $team = StaffMember::query()->get(['id', 'centre_id', 'roles', 'status']);
        $working = $team->where('status', 'active');
        $seesActivity = $me->may(Ability::SeeActivity);

        return [
            'team' => ['active' => $working->count(), 'invited' => $team->where('status', 'invited')->count()],
            'roles' => $working->flatMap(fn (StaffMember $m): array => $m->roles)->countBy()
                ->map(fn (int $n, string $key): array => ['name' => $this->roles->title($key), 'value' => $n])->sortByDesc('value')->values()->all(),
            'patients' => Patient::query()->count(),
            'visitsToday' => $me->may(Ability::SeeDiary) ? $this->visitsToday() : null,
            'hasAddress' => BillSettings::current()->address !== null,
            'hasPrices' => ServicePrice::query()->exists(),
            'week' => $seesActivity ? $this->report->perDay(7) : null,
            'latest' => $seesActivity ? $this->report->latest(5) : [],
        ];
    }

    private function visitsToday(): int
    {
        $today = Country::of(config()->string('platform.country'))->today();

        return Visit::query()->whereNotIn('state', ['cancelled', 'missed'])->where('starts_at', '>=', $today)->where('starts_at', '<', $today->copy()->addDay())->count();
    }
}
