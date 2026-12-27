<?php

declare(strict_types=1);

namespace App\Http\Controllers\Hq;

use App\Access\HqAbility;
use App\Claims\LinkReport;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Which centres can reach the medical aids now. HQ sees the line, never a patient or a claim. */
final class ClaimLinksController extends HqController
{
    public function __invoke(Request $request, LinkReport $report): Response
    {
        $this->allow($request, HqAbility::KeepRunning);

        return Inertia::render('hq/ClaimLinks', [...$this->frame($request), 'page' => $report->forHq()]);
    }
}
