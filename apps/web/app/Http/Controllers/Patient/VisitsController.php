<?php

declare(strict_types=1);

namespace App\Http\Controllers\Patient;

use App\Booking\BookingPlaces;
use App\Booking\PatientDesk;
use App\Http\Controllers\Controller;
use App\Http\Requests\OwnVisitRequest;
use App\Http\Requests\VisitFormRequest;
use App\VisitPackages\MyPackages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Visits of the family, on the website. */
final class VisitsController extends Controller
{
    public function index(Request $request, PatientDesk $desk, MyPackages $packages): Response
    {
        return Inertia::render('me/Visits', [...$desk->visits($this->account($request)), 'family' => $this->names($request), 'ahead' => $packages->any($this->account($request))]);
    }

    public function places(Request $request, BookingPlaces $places, PatientDesk $desk): Response
    {
        $find = mb_substr($request->string('find')->toString(), 0, 60);

        return Inertia::render('me/Places', ['find' => $find, 'places' => $places->find($find), 'mine' => $desk->centres($this->account($request)), 'family' => $this->names($request)]);
    }

    public function create(Request $request, string $centre, PatientDesk $desk): Response
    {
        return Inertia::render('me/Book', [...$this->choices($request, $centre, $desk, null), 'visit' => null]);
    }

    public function store(OwnVisitRequest $request, string $centre, PatientDesk $desk): RedirectResponse
    {
        $made = $desk->book($this->account($request), $centre, $request->string('who')->toString(), $request->wish(), $request->details(), $request->string('key')->toString(), $request->boolean('now'));

        if ($request->boolean('now')) {
            return to_route('me.online', $made)->with('message', $this->done('The doctor is told', 'Read the short points, then wait here. If nobody comes in 15 minutes, you pay nothing.'));
        }

        return to_route('me.visit', $made)->with('message', $this->done('Your visit is booked', 'Tell the doctor about medicines and allergies below. It saves time.'));
    }

    public function show(Request $request, string $link, string $id, PatientDesk $desk): Response
    {
        return Inertia::render('me/Visit', ['visit' => $desk->visit($this->account($request), $link, $id)]);
    }

    public function edit(Request $request, string $link, string $id, PatientDesk $desk): Response
    {
        $visit = $desk->visit($this->account($request), $link, $id);
        $request->mergeIfMissing(['service' => $visit['serviceId']]);

        return Inertia::render('me/Book', [...$this->choices($request, $visit['centreId'], $desk, $id), 'visit' => $visit]);
    }

    public function update(OwnVisitRequest $request, string $link, string $id, PatientDesk $desk): RedirectResponse
    {
        $desk->move($this->account($request), $link, $id, $request->wish());

        return to_route('me.visit', ['link' => $link, 'id' => $id])->with('message', $this->done('Your visit is moved', 'The centre sees the new time.'));
    }

    public function cancel(Request $request, string $link, string $id, PatientDesk $desk): RedirectResponse
    {
        $request->validate(['why' => ['nullable', 'string', 'max:200']]);
        $desk->cancel($this->account($request), $link, $id, $request->string('why')->squish()->toString());

        return to_route('me.visits')->with('message', $this->done('Your visit is cancelled', 'Somebody else can have the time now. Thank you for telling us.'));
    }

    public function arrive(Request $request, string $link, string $id, PatientDesk $desk): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:10']], ['code.*' => 'Type the 4 numbers from the screen in the waiting room.']);
        $desk->arrive($this->account($request), $link, $id, $data['code']);

        return to_route('me.visit', ['link' => $link, 'id' => $id])->with('message', $this->done('You are checked in', 'Sit down. Your number is below.'));
    }

    public function fill(VisitFormRequest $request, string $link, string $id, PatientDesk $desk): RedirectResponse
    {
        $desk->fill($this->account($request), $link, $id, $request->health());

        return to_route('me.visit', ['link' => $link, 'id' => $id])->with('message', $this->done('The doctor can read it now', 'You can change it until the visit starts.'));
    }

    public function connect(Request $request, PatientDesk $desk): RedirectResponse
    {
        $data = $request->validate(['who' => ['required', 'uuid'], 'code' => ['required', 'string', 'max:20']], ['who.*' => 'Choose who the file belongs to.', 'code.*' => 'Type the 8 numbers from the desk.']);
        ['centre' => $centre, 'all' => $all] = $desk->connect($this->account($request), $data['who'], $data['code']);

        return to_route('me.visits')->with('message', $this->done("{$centre} is connected", $all ? 'Visits, values and treatments show in the passport.' : 'You see what you booked. The rest is private: from 12 years on it belongs to the person.'));
    }

    /** @return array<string, mixed> */
    private function choices(Request $request, string $centre, PatientDesk $desk, ?string $visit): array
    {
        $data = $request->validate(['service' => ['nullable', 'uuid'], 'staff' => ['nullable', 'uuid'], 'day' => ['nullable', 'date_format:Y-m-d']]);

        return $desk->form($this->account($request), $centre, $data['service'] ?? null, $data['staff'] ?? null, $data['day'] ?? null, $visit);
    }

    /** @return list<array{id: string, name: string}> */
    private function names(Request $request): array
    {
        return array_values($this->account($request)->people()->oldest()->orderBy('id')->get()->map(fn ($p): array => ['id' => $p->id, 'name' => "{$p->first_name} {$p->last_name}"])->all());
    }
}
