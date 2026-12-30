<?php

declare(strict_types=1);

namespace App\Http\Controllers\Patient;

use App\Http\Controllers\Controller;
use App\TheatreStock\MyImplants;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** What somebody carries in the body, for the website and the app. */
final class ImplantsController extends Controller
{
    public function index(Request $request, MyImplants $mine): Response|JsonResponse
    {
        $page = $mine->page($this->account($request));

        return $request->is('api/*') ? new JsonResponse($page) : Inertia::render('me/Implants', ['page' => $page]);
    }
}
