<?php

declare(strict_types=1);

namespace App\Http\Controllers\Patient;

use App\HospitalApp\MyHospital;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** My hospital: before, in and after, on one page. For the website and for the app. */
final class MyHospitalController extends Controller
{
    public function index(Request $request): Response|JsonResponse
    {
        $page = app(MyHospital::class)->page($this->account($request));

        return $request->is('api/*') ? response()->json($page) : Inertia::render('me/Hospital', ['page' => $page]);
    }
}
