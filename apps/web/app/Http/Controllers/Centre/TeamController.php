<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Country\Country;
use App\Identity\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** Team is asked for per step, not kept: a long-running server may reuse this controller for another centre. */
final class TeamController extends CentreController
{
    public function index(Request $request): Response
    {
        $this->allow($request, Ability::ManageTeam);

        return Inertia::render('centre/Team', [
            ...$this->frame($request),
            'members' => StaffMember::query()->oldest()->get()->map(fn (StaffMember $m): array => [
                'id' => $m->id,
                'name' => $m->name,
                'phone' => Phone::from($m->phone)->masked(),
                'roles' => $m->roles,
                'status' => $m->status === 'invited' && ! $m->mayEnter() ? 'ended' : $m->status,
                'ends' => $m->invitationEnds()?->setTimezone(Country::zone())->format('j M'),
            ])->all(),
            'choices' => array_map(
                fn (array $r): array => ['key' => $r['key'], 'title' => $r['title'], 'group' => $r['group'], 'summary' => $r['summary']],
                $this->roles->rolesOf($this->centre($request)->package),
            ),
        ]);
    }

    public function store(Request $request, Team $team): RedirectResponse
    {
        $this->allow($request, Ability::ManageTeam);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:30'],
            ...$this->roleRules(),
        ], ['name.*' => 'Type the name.', 'phone.*' => 'Type the phone number.', 'roles.*' => 'Choose at least one role.']);

        try {
            $phone = Phone::from($data['phone'], $this->centre($request)->country);
        } catch (InvalidArgumentException) {
            return back()->withErrors(['phone' => 'Check the number. '.Phone::hint()]);
        }

        $member = $team->invite($phone, $data['name'], array_values($data['roles']), $this->me($request));

        return to_route('centre.team')->with('message', $this->done("{$member->name} can sign in now", 'Tell them to use their own phone number. The invitation works for 7 days.'));
    }

    public function update(Request $request, string $member, Team $team): RedirectResponse
    {
        $this->allow($request, Ability::ManageTeam);
        $roles = array_values($request->validate($this->roleRules(), ['roles.*' => 'Choose at least one role.'])['roles']);
        $found = $this->find($member);
        $team->changeRoles($found, $roles, $this->me($request));

        return to_route('centre.team')->with('message', $this->done('Roles are changed', "{$found->name} sees the new menu at the next click."));
    }

    public function stop(Request $request, string $member, Team $team): RedirectResponse
    {
        $this->allow($request, Ability::ManageTeam);
        $found = $this->find($member);
        $team->stop($found, $this->me($request));

        return to_route('centre.team')->with('message', $this->done("Access of {$found->name} is stopped", 'It ended at once, on every device.'));
    }

    public function letBackIn(Request $request, string $member, Team $team): RedirectResponse
    {
        $this->allow($request, Ability::ManageTeam);
        $found = $this->find($member);
        $team->letBackIn($found, $this->me($request));

        return to_route('centre.team')->with('message', $this->done("{$found->name} can work again", 'The roles are the same as before.'));
    }

    public function inviteAgain(Request $request, string $member, Team $team): RedirectResponse
    {
        $this->allow($request, Ability::ManageTeam);
        $found = $this->find($member);
        $team->inviteAgain($found, $this->me($request));

        return to_route('centre.team')->with('message', $this->done("{$found->name} has 7 more days", 'Tell them to sign in with their own phone number.'));
    }

    public function newPassword(Request $request, string $member, Team $team): RedirectResponse
    {
        $this->allow($request, Ability::ManageTeam);
        $found = $this->find($member);
        $team->newPassword($found, $this->me($request));

        return to_route('centre.team')->with('message', $this->done("{$found->name} may choose a new password", 'It works for 24 hours: sign in with a code, then choose the password.'));
    }

    /** The database only finds people of this centre. */
    private function find(string $id): StaffMember
    {
        return StaffMember::query()->findOrFail($id);
    }

    /** @return array<string, list<string>> */
    private function roleRules(): array
    {
        return ['roles' => ['required', 'array', 'min:1', 'max:10'], 'roles.*' => ['string', 'distinct']];
    }
}
