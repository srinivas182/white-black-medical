<?php

declare(strict_types=1);

namespace App\Http\Controllers\Hq;

use App\Access\HqAbility;
use App\Access\RoleBook;
use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\OpenCentre;
use App\Centres\Team;
use App\Country\Country;
use App\Identity\Phone;
use App\Tenancy\CentreContext;
use App\Watch\Eyes;
use App\Watch\NextPlace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** HQ sees which centres exist, never what is inside them. */
final class CentresController extends HqController
{
    public function __construct(RoleBook $roles, private readonly ActivityLog $log)
    {
        parent::__construct($roles);
    }

    public function index(Request $request): Response
    {
        $find = $request->string('find')->squish()->limit(60, '')->toString();
        $perPackage = Centre::query()->whereNull('practice_of')->whereNotIn('status', ['trying', 'retired'])->selectRaw('package, count(*) as n')->groupBy('package')->toBase()->pluck('n', 'package');
        $weeks = array_map(fn (int $back): Carbon => now(Country::zone())->startOfWeek()->subWeeks($back), range(7, 0));
        $recent = Centre::query()->whereNull('practice_of')->whereNotIn('status', ['trying', 'retired'])->where('created_at', '>=', $weeks[0])->pluck('created_at');

        $ends = DB::table('workplaces')->whereNotNull('invitation_ends_at')->whereIn('centre_id', Centre::query()->whereNull('first_opened_at')->select('id'))->groupBy('centre_id')->selectRaw('centre_id, max(invitation_ends_at) as ends')->pluck('ends', 'centre_id');

        return Inertia::render('hq/Centres', [
            ...$this->frame($request),
            'cell' => ['name' => config()->string('platform.cell'), 'used' => Eyes::used(), 'size' => config()->integer('platform.cell_room')],
            'place' => $this->me($request)->may(HqAbility::OpenCentres) ? app(NextPlace::class)->find() : null, 'groups' => $this->me($request)->may(HqAbility::OpenCentres) ? app(NextPlace::class)->groups() : [],
            'packages' => array_map(fn (array $p): array => ['key' => $p['key'], 'title' => $p['title'], 'centres' => (int) ($perPackage[$p['key']] ?? 0)], $this->roles->packages()),
            'weeks' => [
                'labels' => array_map(fn (Carbon $w): string => $w->format('j M'), $weeks),
                'values' => array_map(fn (Carbon $w): int => $recent->filter(fn (Carbon $c): bool => $c->betweenIncluded($w, $w->copy()->endOfWeek()))->count(), $weeks),
            ],
            // With 1 000 centres the newest 50 are not enough.
            'find' => $find,
            'centres' => Centre::query()->whereNull('practice_of')->whereNotIn('status', ['trying', 'retired'])->when($find !== '', fn ($q) => $q->where('name', 'ilike', '%'.addcslashes($find, '%_\\').'%'))->latest()->latest('id')->limit(50)->get()->map(fn (Centre $c): array => [
                'id' => $c->id, 'name' => $c->name, 'package' => $this->roles->packageTitle($c->package), 'cell' => $c->cell, 'opened' => $c->created_at->format('j M Y'),
                // HQ knows only if somebody has come in, not who or what they do.
                'state' => $c->first_opened_at !== null ? 'working' : (isset($ends[$c->id]) && now()->lt($ends[$c->id]) ? 'invited' : 'ended'),
            ])->all(),
        ]);
    }

    public function store(Request $request, OpenCentre $opener, NextPlace $place): RedirectResponse
    {
        $this->allow($request, HqAbility::OpenCentres);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique(Centre::class, 'name')],
            'package' => ['required', Rule::in(array_column($this->roles->packages(), 'key'))],
            'owner_name' => ['required', 'string', 'max:120'],
            'owner_phone' => ['required', 'string', 'max:30'],
        ], ['name.unique' => 'A centre with this name exists. Add the place, for example the suburb.', 'name.*' => 'Type the name of the centre.', 'package.*' => 'Choose a package.', 'owner_name.*' => 'Type the name of the owner.', 'owner_phone.*' => 'Type the phone number of the owner.']);

        try {
            $phone = Phone::from($data['owner_phone'], config()->string('platform.country'));
        } catch (InvalidArgumentException) {
            return back()->withErrors(['owner_phone' => 'Check the number. '.Phone::hint()]);
        }

        $place->letHere($request);
        $centre = $opener->open($data['name'], $data['package'], $phone, $data['owner_name'], $this->me($request));

        return to_route('hq.centres')->with('message', $this->done("{$centre->name} is open", "{$data['owner_name']} can sign in with their phone number and invite the team."));
    }

    /** Works only as long as nobody has come in. After that the centre invites its own people. */
    public function inviteAgain(Request $request, string $centre, CentreContext $context, Team $team, OpenCentre $opener): RedirectResponse
    {
        $this->allow($request, HqAbility::OpenCentres);
        $found = Centre::query()->whereNull('first_opened_at')->findOrFail($centre);
        [$name, $phone] = $context->run($found->id, function () use ($team): array {
            $owner = $team->inviteOwnerAgain();

            return [$owner->name, $owner->phone];
        });
        $opener->tellOwner($found, $name, $phone);
        $this->log->hq($this->me($request), 'centre.owner_invited_again', ['centre' => $found->name]);

        return to_route('hq.centres')->with('message', $this->done("The owner of {$found->name} has 7 more days", 'We have sent a new message.'));
    }
}
