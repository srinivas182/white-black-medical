<?php

declare(strict_types=1);

namespace App\Http\Controllers\Hq;

use App\Access\HqAbility;
use App\WardPlan\WardPlanPages;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** How far each hospital is with its wards. Numbers only. */
final class WardByWardController extends HqController
{
    public function index(Request $request, WardPlanPages $pages): Response
    {
        $this->allow($request, HqAbility::OpenCentres);

        return Inertia::render('hq/WardByWard', [...$this->frame($request), 'page' => $pages->hq()]);
    }
}
