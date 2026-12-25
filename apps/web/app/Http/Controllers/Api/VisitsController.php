<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Booking\BookingPlaces;
use App\Booking\PatientDesk;
use App\Http\Controllers\Controller;
use App\Http\Requests\OwnVisitRequest;
use App\Http\Requests\VisitFormRequest;
use App\VisitPackages\MyPackages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Visits of the family, for the patient app. */
final class VisitsController extends Controller
{
    public function index(Request $request, PatientDesk $desk, MyPackages $packages): JsonResponse
    {
        return response()->json([...$desk->visits($this->account($request)), 'ahead' => $packages->any($this->account($request))]);
    }

    public function places(Request $request, BookingPlaces $places, PatientDesk $desk): JsonResponse
    {
        return response()->json(['places' => $places->find(mb_substr($request->string('find')->toString(), 0, 60)), 'mine' => $desk->centres($this->account($request))]);
    }

    public function form(Request $request, string $centre, PatientDesk $desk): JsonResponse
    {
        $data = $request->validate(['service' => ['nullable', 'uuid'], 'staff' => ['nullable', 'uuid'], 'day' => ['nullable', 'date_format:Y-m-d'], 'visit' => ['nullable', 'uuid']]);

        return response()->json($desk->form($this->account($request), $centre, $data['service'] ?? null, $data['staff'] ?? null, $data['day'] ?? null, $data['visit'] ?? null));
    }

    public function store(OwnVisitRequest $request, string $centre, PatientDesk $desk): JsonResponse
    {
        return response()->json($desk->book($this->account($request), $centre, $request->string('who')->toString(), $request->wish(), $request->details(), $request->string('key')->toString(), $request->boolean('now')), 201);
    }

    public function show(Request $request, string $link, string $id, PatientDesk $desk): JsonResponse
    {
        return response()->json(['visit' => $desk->visit($this->account($request), $link, $id)]);
    }

    public function update(OwnVisitRequest $request, string $link, string $id, PatientDesk $desk): JsonResponse
    {
        $desk->move($this->account($request), $link, $id, $request->wish());

        return $this->show($request, $link, $id, $desk);
    }

    public function cancel(Request $request, string $link, string $id, PatientDesk $desk): JsonResponse
    {
        $request->validate(['why' => ['nullable', 'string', 'max:200']]);
        $desk->cancel($this->account($request), $link, $id, $request->string('why')->squish()->toString());

        return $this->show($request, $link, $id, $desk);
    }

    public function arrive(Request $request, string $link, string $id, PatientDesk $desk): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:10']], ['code.*' => 'Type the 4 numbers from the screen in the waiting room.']);
        $desk->arrive($this->account($request), $link, $id, $data['code']);

        return $this->show($request, $link, $id, $desk);
    }

    public function fill(VisitFormRequest $request, string $link, string $id, PatientDesk $desk): JsonResponse
    {
        $desk->fill($this->account($request), $link, $id, $request->health());

        return $this->show($request, $link, $id, $desk);
    }

    public function connect(Request $request, PatientDesk $desk): JsonResponse
    {
        $data = $request->validate(['who' => ['required', 'uuid'], 'code' => ['required', 'string', 'max:20']], ['who.*' => 'Choose who the file belongs to.', 'code.*' => 'Type the 8 numbers from the desk.']);

        return response()->json($desk->connect($this->account($request), $data['who'], $data['code']));
    }
}
