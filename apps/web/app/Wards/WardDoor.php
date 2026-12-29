<?php

declare(strict_types=1);

namespace App\Wards;

use App\Access\Ability;
use App\Centres\Centre;
use App\Centres\CentreHome;
use App\Centres\StaffMember;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** What somebody sees at a closed door: which ward, no name, and the way to open it now. */
final readonly class WardDoor
{
    public function __construct(private WardGate $gate, private CentreHome $home) {}

    /**
     * @param  'patient'|'stay'|'admission'|'coming'  $kind
     * @return ?Response Null: go on
     */
    public function stop(Request $request, Centre $centre, StaffMember $me, string $kind, string $id): ?Response
    {
        // Whoever works only on the wards opens nobody who has no stay. That does not depend on a rule of the hospital.
        abort_if($kind === 'patient' && Ability::onWardsOnly($me->roles) && ! $this->gate->known($id), 403);
        $door = $this->gate->shut($centre, $me, $kind, $id);

        if ($door === null) {
            return null;
        }

        $words = 'This patient is on another ward. If you need it now, open the page of the patient on the website and say why.';

        if ($request->is('api/*')) {
            return response()->json(['code' => 'other_ward', 'message' => ['kind' => 'stopped', 'title' => 'Another ward', 'text' => $words]], 403);
        }

        if (! $request->isMethod('GET')) {
            return back()->with('message', ['kind' => 'stopped', 'title' => 'Another ward', 'text' => $words]);
        }

        // Kept here, so nobody can send somebody to another address with it.
        $request->session()->put('ward_door', $request->getRequestUri());
        $mine = $this->gate->wards($centre, $me) ?? [];

        return Inertia::render('centre/WardDoor', [...$this->home->frame($centre, $me), 'door' => [
            'patient' => $door['patient'], 'ward' => $door['ward'] === null ? null : Ward::query()->whereKey($door['ward'])->value('name'), 'mine' => array_values(Ward::query()->whereKey($mine)->orderBy('name')->pluck('name')->all()), 'minutes' => $this->gate->rule($centre)->open_minutes ?? 0,
        ]])->toResponse($request);
    }
}
