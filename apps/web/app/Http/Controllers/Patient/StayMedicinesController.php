<?php

declare(strict_types=1);

namespace App\Http\Controllers\Patient;

use App\Http\Controllers\Controller;
use App\StayMedicines\MyMedicines;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The medicine list of a stay, as the ward released it. For the website and for the app. */
final class StayMedicinesController extends Controller
{
    public function index(Request $request): Response|JsonResponse
    {
        $page = app(MyMedicines::class)->page($this->account($request));

        return $request->is('api/*') ? response()->json($page) : Inertia::render('me/StayMedicines', ['page' => $page]);
    }
}
