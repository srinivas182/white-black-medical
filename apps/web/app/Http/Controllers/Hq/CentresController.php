<?php

declare(strict_types=1);

namespace App\Http\Controllers\Hq;

use App\Access\HqAbility;
use App\Access\RoleBook;
use App\Centres\Centre;
use App\Centres\OpenCentre;
use App\Http\Controllers\Controller;
use App\Identity\HqMember;
use App\Identity\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use RuntimeException;

/** HQ sees which centres exist, never what is inside them. */
final class CentresController extends Controller
{
    public function __construct(private readonly RoleBook $roles) {}

    public function index(Request $request): Response
    {
        $me = $this->me($request);
        $perPackage = Centre::query()->selectRaw('package, count(*) as n')->groupBy('package')->toBase()->pluck('n', 'package');
        $weeks = array_map(fn (int $back): Carbon => now('Africa/Johannesburg')->startOfWeek()->subWeeks($back), range(7, 0));
        $recent = Centre::query()->where('created_at', '>=', $weeks[0])->pluck('created_at');

        return Inertia::render('hq/Centres', [
            'me' => ['name' => $me->name, 'role' => $this->roles->title($me->role)],
            'mayOpen' => $me->may(HqAbility::OpenCentres),
            'cell' => ['name' => config()->string('platform.cell'), 'used' => Centre::query()->where('cell', config()->string('platform.cell'))->count(), 'size' => 1000],
            'packages' => array_map(fn (array $p): array => ['key' => $p['key'], 'title' => $p['title'], 'centres' => (int) ($perPackage[$p['key']] ?? 0)], $this->roles->packages()),
            'weeks' => [
                'labels' => array_map(fn (Carbon $w): string => $w->format('j M'), $weeks),
                'values' => array_map(fn (Carbon $w): int => $recent->filter(fn (Carbon $c): bool => $c->betweenIncluded($w, $w->copy()->endOfWeek()))->count(), $weeks),
            ],
            'centres' => Centre::query()->latest()->limit(50)->get()->map(fn (Centre $c): array => [
                'id' => $c->id, 'name' => $c->name, 'package' => $this->roles->packageTitle($c->package), 'cell' => $c->cell, 'opened' => $c->created_at->format('j M Y'),
            ])->all(),
        ]);
    }

    public function store(Request $request, OpenCentre $opener): RedirectResponse
    {
        $me = $this->me($request);
        abort_unless($me->may(HqAbility::OpenCentres), 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique(Centre::class, 'name')],
            'package' => ['required', Rule::in(array_column($this->roles->packages(), 'key'))],
            'owner_name' => ['required', 'string', 'max:120'],
            'owner_phone' => ['required', 'string', 'max:30'],
        ], ['name.unique' => 'A centre with this name exists. Add the place, for example the suburb.', 'name.*' => 'Type the name of the centre.', 'package.*' => 'Choose a package.', 'owner_name.*' => 'Type the name of the owner.', 'owner_phone.*' => 'Type the phone number of the owner.']);

        try {
            $phone = Phone::from($data['owner_phone'], config()->string('platform.country'));
        } catch (InvalidArgumentException) {
            return back()->withErrors(['owner_phone' => 'Check the number. It has 10 digits, for example 082 123 4567.']);
        }

        $centre = $opener->open($data['name'], $data['package'], $phone, $data['owner_name'], $me);

        return to_route('hq.centres')->with('message', $this->done("{$centre->name} is open", "{$data['owner_name']} can sign in with their phone number and invite the team."));
    }

    private function me(Request $request): HqMember
    {
        $me = $request->attributes->get(HqMember::class);

        return $me instanceof HqMember ? $me : throw new RuntimeException('HQ is not open.');
    }
}
