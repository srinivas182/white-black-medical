<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\HospitalApp\AppPages;
use App\HospitalApp\AppRules;
use App\Updates\Updates;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Where patients of this hospital stop in the app, and what they ask. */
final class PatientAppController extends CentreController
{
    public function index(Request $request, AppPages $pages, Updates $updates): Response
    {
        $this->allow($request, Ability::SeePatientApp);
        abort_unless($updates->has(AppRules::UPDATE, $this->centre($request)), 404);

        return Inertia::render('centre/PatientApp', [...$this->frame($request), 'board' => $pages->centre($this->centre($request))]);
    }
}
