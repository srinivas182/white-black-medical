<?php

declare(strict_types=1);

namespace App\Http\Controllers\Hq;

use App\Access\HqAbility;
use App\Activity\ActivityLog;
use App\HospitalReports\HospitalMonths;
use App\Reports\HqReport;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Trends over many centres. There is no way from here into one of them. */
final class TrendsController extends HqController
{
    public function index(Request $request, HqReport $report, ActivityLog $log): Response
    {
        $this->allow($request, HqAbility::SeeTrends);
        $log->hq($this->me($request), 'trends.opened');

        return Inertia::render('hq/Trends', [...$this->frame($request), 'trends' => $report->page()]);
    }

    public function hospitals(Request $request, HospitalMonths $months, ActivityLog $log): Response
    {
        $this->allow($request, HqAbility::SeeTrends);
        $log->hq($this->me($request), 'trends.opened');

        return Inertia::render('hq/HospitalTrends', [...$this->frame($request), 'trends' => $months->page()]);
    }
}
