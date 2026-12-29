<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Ambulances\AmbulanceDesk;
use App\Ambulances\AmbulancePages;
use App\Ambulances\AmbulanceRules;
use App\Country\Country;
use App\Http\Middleware\PlacePage;
use App\Identity\Phone;
use App\Patients\Patient;
use App\Refusal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** Asking an ambulance service for a trip, and following it. */
final class AmbulancesController extends CentreController
{
    private const array SPOT = ['lat' => ['nullable', 'numeric', 'between:-90,90'], 'long' => ['nullable', 'numeric', 'between:-180,180', 'required_with:lat']];

    public function index(Request $request): Response
    {
        $this->open($request);

        return Inertia::render('centre/Ambulances', [...$this->frame($request), 'board' => app(AmbulancePages::class)->board($this->centre($request), $this->me($request)->may(Ability::KeepAmbulances))]);
    }

    public function form(Request $request): Response
    {
        $this->open($request);
        $file = $request->integer('file');
        $patient = $file > 0 && $this->me($request)->may(Ability::SeePatients) ? Patient::query()->where('file_number', $file)->first() : null;

        return Inertia::render('centre/AmbulanceAsk', [...$this->frame($request), 'form' => app(AmbulancePages::class)->form($this->centre($request), $this->me($request), $patient)]);
    }

    public function ask(Request $request, AmbulanceDesk $desk, AmbulanceRules $rules): RedirectResponse
    {
        $this->open($request);
        $spot = fn (string $of): array => [$of => ['required', 'array:name,address,lat,long'], "{$of}.name" => ['required', 'string', 'min:2', 'max:80'], "{$of}.address" => ['required', 'string', 'min:4', 'max:200'], "{$of}.lat" => self::SPOT['lat'], "{$of}.long" => ['nullable', 'numeric', 'between:-180,180', "required_with:{$of}.lat"]];
        $said = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'], 'born' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today', 'required_with:file'], 'file' => ['nullable', 'integer', 'min:1'], 'words' => ['required', 'string', 'min:3', 'max:600'],
            'call_name' => ['required', 'string', 'min:2', 'max:100'], 'call_phone' => ['required', 'string', 'min:5', 'max:30'], ...$spot('from'), ...$spot('to'), 'level' => ['required', Rule::in($rules->levels)], 'can' => ['present', 'array'], 'can.*' => [Rule::in(array_keys($rules->can))],
            'at' => ['nullable', 'date_format:Y-m-d\TH:i'], 'services' => ['required', 'array', 'min:1'], 'services.*' => ['uuid', 'distinct'], 'called' => ['accepted'], 'key' => ['required', 'uuid'],
        ], ['name.*' => 'Type who the patient is. If nobody knows: Unknown, and what you see.', 'born.*' => 'Type the birth date, or leave it empty.', 'file.*' => 'Type the number of the file.', 'words.*' => 'Write what the crew has to know, 3 to 600 letters.', 'call_name.*' => 'Type a name.', 'call_phone.*' => 'Type a phone number.',
            'from.name.*' => 'Type the area or the town.', 'to.name.*' => 'Type the area or the town.', 'from.address.*' => 'Where is the patient? At least 4 letters.', 'to.address.*' => 'Where does the patient go? At least 4 letters.', 'level.*' => 'Choose what the crew has to be.', 'at.*' => 'Choose day and time.', 'services.*' => 'Choose at least one service.', 'called.*' => 'Read this, and tick it.']);
        /** @param array{name: ?string, address: string, lat?: mixed, long?: mixed} $p */
        $place = fn (array $p): array => ['name' => $this->plain($p['name'] ?? ''), 'address' => $this->plain($p['address']), 'lat' => isset($p['lat'], $p['long']) ? round((float) $p['lat'], 5) : null, 'long' => isset($p['lat'], $p['long']) ? round((float) $p['long'], 5) : null];
        $ask = $desk->ask([
            'who' => ['name' => $this->plain($said['name']), 'born' => $said['born'] ?? null], 'patient' => isset($said['file']) ? (int) $said['file'] : null, 'words' => trim($said['words']), 'call' => ['name' => $this->plain($said['call_name']), 'phone' => $this->plain($said['call_phone'])],
            'from' => $place($said['from']), 'to' => $place($said['to']), 'level' => $said['level'], 'can' => array_values(array_unique($said['can'])), 'at' => isset($said['at']) ? Carbon::createFromFormat('Y-m-d\TH:i', $said['at'], Country::of($this->centre($request)->country)->timezone)?->utc() : null, 'services' => array_values($said['services']), 'key' => $said['key'],
        ], $this->centre($request), $this->me($request));

        return to_route('centre.ambulances.one', $ask->id)->with('message', $this->done('The request has gone out', 'Stay on this page until somebody says yes. If nobody answers, call.'));
    }

    public function show(Request $request): Response
    {
        $this->open($request);

        return Inertia::render('centre/AmbulanceTrip', [...$this->frame($request), 'trip' => app(AmbulancePages::class)->one($this->named($request, 'ambulance'), $this->centre($request))]);
    }

    public function say(Request $request, AmbulanceDesk $desk): RedirectResponse
    {
        $this->open($request);
        $words = $request->validate(['words' => ['required', 'string', 'min:2', 'max:300']], ['words.*' => 'Write a few words, at most 300 letters.'])['words'];
        $desk->say($this->named($request, 'ambulance'), $this->plain($words), $this->me($request));

        return $this->to($request, 'Written', 'The crew reads it on this page. If it is urgent, call.');
    }

    public function off(Request $request, AmbulanceDesk $desk, AmbulanceRules $rules): RedirectResponse
    {
        $this->open($request);
        $why = $request->validate(['why' => ['required', Rule::in(array_keys($rules->off))]], ['why.*' => 'Choose a reason.'])['why'];
        $desk->off($this->named($request, 'ambulance'), $why, $this->me($request), $this->centre($request));

        return $this->to($request, 'It is ended', 'If a team was on the way, its control room gets a message. Call too.');
    }

    public function keep(Request $request): Response
    {
        $this->open($request, Ability::KeepAmbulances);
        $request->attributes->set(PlacePage::class, true);

        return Inertia::render('centre/AmbulanceServices', [...$this->frame($request), 'page' => app(AmbulancePages::class)->keep($this->centre($request))]);
    }

    public function invite(Request $request, AmbulanceDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::KeepAmbulances);
        $said = $request->validate(['name' => ['required', 'string', 'min:2', 'max:120'], 'person' => ['required', 'string', 'min:2', 'max:100'], 'phone' => ['required', 'string', 'max:30'], 'licence' => ['required', 'date_format:Y-m-d'], 'seen' => ['accepted'], 'key' => ['required', 'uuid']],
            ['name.*' => 'Type the name of the service.', 'person.*' => 'Type the name of the person.', 'phone.*' => 'Type a phone number.', 'licence.*' => 'Until which day is the licence good?', 'seen.*' => 'Look at the licence first, and tick it.']);

        try {
            $phone = Phone::from($said['phone']);
        } catch (InvalidArgumentException) {
            throw new Refusal('Look at the phone number again. For example '.Phone::example().'.');
        }

        $desk->invite($this->plain($said['name']), $this->plain($said['person']), $phone, $said['licence'], $said['key'], $this->centre($request), $this->me($request));

        return $this->kept("{$this->plain($said['person'])} is invited", 'You can ask this service as soon as this person has signed in.');
    }

    public function licence(Request $request, AmbulanceDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::KeepAmbulances);
        $desk->licence($this->named($request, 'carrier'), $request->validate(['licence' => ['required', 'date_format:Y-m-d']], ['licence.*' => 'Choose the last day of the new licence.'])['licence'], $this->centre($request), $this->me($request));

        return $this->kept('Saved', 'The service can be asked until this day.');
    }

    public function stop(Request $request, AmbulanceDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::KeepAmbulances);
        $desk->stop($this->named($request, 'carrier'), $this->me($request));

        return $this->kept('It is ended', 'This service sees nothing of you any more. Old trips stay in your list.');
    }

    public function place(Request $request, AmbulanceDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::KeepAmbulances);
        $said = $request->validate(['name' => ['required', 'string', 'min:2', 'max:80'], 'address' => ['required', 'string', 'min:4', 'max:200'], ...self::SPOT, 'key' => ['required', 'uuid']], ['name.*' => 'Type a name, for example Main gate.', 'address.*' => 'Type the address.', 'lat.*' => 'We could not read the place.', 'long.*' => 'We could not read the place.']);
        $desk->place(['name' => $this->plain($said['name']), 'address' => $this->plain($said['address']), 'lat' => isset($said['lat'], $said['long']) ? round((float) $said['lat'], 5) : null, 'long' => isset($said['lat'], $said['long']) ? round((float) $said['long'], 5) : null], $said['key'], $this->me($request));

        return $this->kept('Saved', 'It can be chosen in each request now.');
    }

    public function placeOff(Request $request, AmbulanceDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::KeepAmbulances);
        $desk->placeOff($this->named($request, 'gate'), $this->me($request));

        return $this->kept('Taken away', 'Old requests keep it.');
    }

    private function kept(string $title, string $text): RedirectResponse
    {
        return to_route('centre.ambulances.services')->with('message', $this->done($title, $text));
    }

    private function to(Request $request, string $title, string $text): RedirectResponse
    {
        return to_route('centre.ambulances.one', $this->named($request, 'ambulance'))->with('message', $this->done($title, $text));
    }

    private function plain(string $words): string
    {
        return str($words)->squish()->toString();
    }

    private function open(Request $request, Ability $needs = Ability::AskAmbulances): void
    {
        abort_unless(app(AmbulanceDesk::class)->on($this->centre($request)), 404);
        $this->allow($request, $needs);
    }
}
