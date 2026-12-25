<?php

declare(strict_types=1);

namespace App\Http\Controllers\Patient;

use App\Http\Controllers\Controller;
use App\Scripts\MyScripts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The prescriptions of the family with the code for the pharmacy. */
final class ScriptsController extends Controller
{
    public function index(Request $request, MyScripts $scripts): Response
    {
        return Inertia::render('me/Scripts', ['scripts' => $scripts->all($this->account($request))]);
    }

    public function list(Request $request, MyScripts $scripts): JsonResponse
    {
        return response()->json(['scripts' => $scripts->all($this->account($request))])->header('Cache-Control', 'no-store, private');
    }
}
