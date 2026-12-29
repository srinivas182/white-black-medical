<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Ambulances\AmbulancePages;
use App\Ambulances\AmbulancePerson;
use App\Ambulances\AmbulanceRoom;
use App\Ambulances\AmbulanceRules;
use App\Ambulances\AmbulanceService;
use App\Http\Middleware\EnterAmbulance;
use App\Identity\Phone;
use App\Refusal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/** The pages of an ambulance service: requests of centres, own teams and people. Who a patient is stands there only during the trip. */
final class AmbulanceController extends Controller
{
    public function __construct(private readonly AmbulanceRules $rules) {}

    /** An invitation of a centre. The person opens a new service, or takes the one where it works already. */
    public function invitation(Request $request): Response
    {
        $door = $this->named($request, 'door');
        DB::table('ambulance_doors')->where(['id' => $door, 'account_id' => $this->account($request)->id])->whereNull('service_id')->exists() || abort(404);

        return Inertia::render('ambulance/Join', ['door' => $door, 'services' => AmbulanceService::query()->whereIn('id', AmbulancePerson::query()->where(['account_id' => $this->account($request)->id, 'role' => 'room', 'state' => 'active'])->select('service_id'))->orderBy('name')->get(['id', 'name'])->toArray()]);
    }

    public function join(Request $request): SymfonyResponse
    {
        $said = $request->validate(['service' => ['nullable', 'uuid'], 'name' => ['nullable', 'required_without:service', 'string', 'min:2', 'max:120'], 'phone' => ['nullable', 'required_without:service', 'string', 'max:30']], ['service.*' => 'Choose a service.', 'name.*' => 'Type the name of your service.', 'phone.*' => 'Type the phone number of your control room.']);
        $of = app(AmbulanceRoom::class)->join($this->named($request, 'door'), $said['service'] ?? null, $this->plain($said['name'] ?? ''), $this->plain($said['phone'] ?? ''), $this->account($request));
        EnterAmbulance::choose($request, $of->id);

        $request->session()->flash('message', $this->done('You are in', 'Now write down your teams, and say which ones work today.'));

        // A whole new page, because only then the browser asks if the place may be shared.
        return Inertia::location(route('ambulance.home'));
    }

    public function home(Request $request): Response
    {
        return Inertia::render('ambulance/Requests', [...$this->frame($request), 'page' => app(AmbulancePages::class)->room($this->person($request))]);
    }

    public function trip(Request $request): Response
    {
        $trip = app(AmbulancePages::class)->trip($this->named($request, 'ride'), $this->person($request)) ?? abort(404);

        return Inertia::render('ambulance/Trip', [...$this->frame($request), 'trip' => $trip]);
    }

    public function take(Request $request, AmbulanceRoom $room): RedirectResponse
    {
        [$team, $minutes] = $this->sent($request);
        $room->take($this->person($request), $this->named($request, 'ride'), $team, $minutes);

        return $this->back($request, 'It is yours', 'The centre sees when you come. Now you can read who the patient is.');
    }

    public function changeTeam(Request $request, AmbulanceRoom $room): RedirectResponse
    {
        [$team, $minutes] = $this->sent($request);
        $room->changeTeam($this->person($request), $this->named($request, 'ride'), $team, $minutes);

        return $this->back($request, 'Saved', 'The centre sees the team and the time.');
    }

    public function no(Request $request, AmbulanceRoom $room): RedirectResponse
    {
        $why = $request->validate(['why' => ['required', Rule::in(array_keys($this->rules->no))]], ['why.*' => 'Choose a reason.'])['why'];
        $room->no($this->person($request), $this->named($request, 'ride'), $why);

        return to_route('ambulance.home')->with('message', $this->done('The centre knows it', 'Thank you for the quick answer.'));
    }

    public function giveBack(Request $request, AmbulanceRoom $room): RedirectResponse
    {
        $why = $request->validate(['why' => ['required', Rule::in(array_keys($this->rules->back))]], ['why.*' => 'Choose a reason.'])['why'];
        $room->giveBack($this->person($request), $this->named($request, 'ride'), $why);

        return to_route('ambulance.home')->with('message', $this->done('Given back', 'Call the centre too. They need somebody else now.'));
    }

    /** On the way, there, gone, arrived, words, handed over. */
    public function step(Request $request, AmbulanceRoom $room): RedirectResponse
    {
        [$me, $ride, $step] = [$this->person($request), $this->named($request, 'ride'), $this->named($request, 'step')];

        if ($step === 'say') {
            $room->say($me, $ride, $this->plain($request->validate(['words' => ['required', 'string', 'min:2', 'max:300']], ['words.*' => 'Write a few words, at most 300 letters.'])['words']));

            return $this->back($request, 'The centre reads it', 'If it is urgent, call.');
        }

        if ($step === 'handed') {
            $said = $request->validate(['name' => ['required', 'string', 'min:2', 'max:100'], 'job' => ['required', 'string', 'min:2', 'max:100']], ['name.*' => 'Type who has taken over.', 'job.*' => 'Type the work of this person, for example nurse.']);
            $room->hand($me, $ride, $this->plain($said['name']), $this->plain($said['job']));

            return to_route('ambulance.home')->with('message', $this->done('Handed over', 'What stood here about the patient is closed now.'));
        }

        $room->next($me, $ride, $step);

        return $this->back($request, ['way' => 'You are on the way', 'there' => 'You are at the door', 'left' => 'You are on the road with the patient', 'arrived' => 'You have arrived'][$step], 'The centre sees it with the time.');
    }

    public function crew(Request $request): Response
    {
        return Inertia::render('ambulance/Teams', [...$this->frame($request), 'page' => app(AmbulancePages::class)->crew($this->person($request))]);
    }

    public function saveTeam(Request $request, AmbulanceRoom $room): RedirectResponse
    {
        $said = $request->validate(['name' => ['required', 'string', 'min:1', 'max:60'], 'level' => ['required', Rule::in($this->rules->levels)], 'can' => ['present', 'array'], 'can.*' => [Rule::in(array_keys($this->rules->can))]], ['name.*' => 'Type a name, for example Team 3.', 'level.*' => 'Choose what this team can do.', 'can.*' => 'Choose from the list.']);
        $id = $request->route('team');
        $room->saveTeam($this->person($request)->service_id, is_string($id) ? $id : null, ['name' => $this->plain($said['name']), 'level' => $said['level'], 'can' => array_values(array_unique($said['can']))]);

        return to_route('ambulance.teams')->with('message', $this->done('Saved', 'The team stands in the list.'));
    }

    public function turnTeam(Request $request, AmbulanceRoom $room): RedirectResponse
    {
        [$me, $to] = [$this->person($request), $this->named($request, 'to')];
        $me->room() || ($to !== 'gone' && $me->team_id === $this->named($request, 'team')) || abort(404);
        /** @var 'on'|'off'|'gone' $to */
        $room->turnTeam($me->service_id, $this->named($request, 'team'), $to);

        return back()->with('message', ['on' => $this->done('This team works now', 'Share where it is, then the nearest one is found.'), 'off' => $this->done('This team has finished', 'We have forgotten where it was.'), 'gone' => $this->done('Taken off the list', 'Old trips stay as they were.')][$to]);
    }

    public function spot(Request $request, AmbulanceRoom $room): RedirectResponse
    {
        $me = $this->person($request);
        $me->room() || $me->team_id === $this->named($request, 'team') || abort(404);
        $said = $request->validate(['lat' => ['required', 'numeric', 'between:-90,90'], 'long' => ['required', 'numeric', 'between:-180,180']], ['lat.*' => 'We could not read the place.', 'long.*' => 'We could not read the place.']);
        $room->spot($me->service_id, $this->named($request, 'team'), (float) $said['lat'], (float) $said['long']);

        return back()->with('message', $this->done('The place is shared', 'Only the newest one is kept. Share it again when you have moved.'));
    }

    public function invite(Request $request, AmbulanceRoom $room): RedirectResponse
    {
        $said = $request->validate(['name' => ['required', 'string', 'min:2', 'max:100'], 'phone' => ['required', 'string', 'max:30'], 'role' => ['required', Rule::in(['room', 'crew'])], 'team' => ['nullable', 'required_if:role,crew', 'uuid']], ['name.*' => 'Type the name.', 'phone.*' => 'Type a phone number.', 'role.*' => 'Choose the work.', 'team.*' => 'Choose a team.']);

        try {
            $phone = Phone::from($said['phone']);
        } catch (InvalidArgumentException) {
            throw new Refusal('Look at the phone number again. For example '.Phone::example().'.');
        }

        $room->invite($this->part($request, AmbulanceService::class), $phone, $this->plain($said['name']), $said['role'], $said['team'] ?? null);

        return to_route('ambulance.teams')->with('message', $this->done("{$this->plain($said['name'])} is invited", "The message went out. The invitation works for {$this->rules->number('invitationDays')} days."));
    }

    public function stopPerson(Request $request, AmbulanceRoom $room): RedirectResponse
    {
        $room->stopPerson($this->person($request), $this->named($request, 'person'));

        return to_route('ambulance.teams')->with('message', $this->done('The access is stopped', 'The next click of this person is refused.'));
    }

    /** @return array{string, int} */
    private function sent(Request $request): array
    {
        $most = $this->rules->number('mostMinutes');
        $said = $request->validate(['team' => ['required', 'uuid'], 'minutes' => ['required', 'integer', 'between:0,'.($most * $this->rules->number('aheadDays'))]], ['team.*' => 'Choose a team.', 'minutes.*' => 'In how many minutes is the team at the door?']);

        return [$said['team'], (int) $said['minutes']];
    }

    private function back(Request $request, string $title, string $text): RedirectResponse
    {
        return to_route('ambulance.trip', $this->named($request, 'ride'))->with('message', $this->done($title, $text));
    }

    /** @return array{frame: array<string, mixed>} */
    private function frame(Request $request): array
    {
        $me = $this->person($request);

        return ['frame' => ['service' => $this->part($request, AmbulanceService::class)->name, 'me' => $me->name, 'room' => $me->room()]];
    }

    private function person(Request $request): AmbulancePerson
    {
        return $this->part($request, AmbulancePerson::class);
    }

    private function plain(string $words): string
    {
        return str($words)->squish()->toString();
    }

    /**
     * @template T of object
     *
     * @param  class-string<T>  $class
     * @return T
     */
    private function part(Request $request, string $class): object
    {
        $part = $request->attributes->get($class);

        return $part instanceof $class ? $part : throw new RuntimeException('No ambulance service is open.');
    }
}
