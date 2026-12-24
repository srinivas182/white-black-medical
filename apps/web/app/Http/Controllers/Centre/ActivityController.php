<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Activity\ActivityReport;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class ActivityController extends CentreController
{
    public function __invoke(Request $request, ActivityReport $report): Response
    {
        $this->allow($request, Ability::SeeActivity);

        return Inertia::render('centre/Activity', [
            ...$this->frame($request),
            'days' => $report->perDay(14, 'j M'),
            'lines' => $report->latest(100),
        ]);
    }
}
