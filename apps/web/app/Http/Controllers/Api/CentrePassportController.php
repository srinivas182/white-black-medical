<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Centre\CentreController as InsideCentre;
use App\Http\Controllers\Centre\OpensPassports;
use App\Sharing\SharedDoor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The care app asks for a passport and opens it. The app then loads the page of SharedPassportController. */
final class CentrePassportController extends InsideCentre
{
    use OpensPassports;

    public function ask(Request $request, SharedDoor $door): JsonResponse
    {
        $this->askFor($request, $this->patientOf($request), $door);

        return response()->json(['ok' => true]);
    }

    public function open(Request $request, SharedDoor $door): JsonResponse
    {
        $this->openWith($request, $this->patientOf($request), $door);

        return response()->json(['ok' => true]);
    }

    private function patientOf(Request $request): string
    {
        $id = $request->route('patient');

        return is_string($id) ? $id : abort(404);
    }
}
