<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Access\Ability;
use App\Http\Controllers\Centre\CentreController as InsideCentre;
use App\Http\Controllers\Centre\ReportsIncidents;
use App\Safety\IncidentDesk;
use App\Safety\NoticeDesk;
use App\Safety\SafetyReport;
use App\Safety\SafetyRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Safety in the care app: report, and answer notices. The rest is on the website. */
final class SafetyController extends InsideCentre
{
    use ReportsIncidents;

    public function index(Request $request, SafetyReport $report): JsonResponse
    {
        $this->allow($request, Ability::ReportIncident);
        $page = $report->page($this->me($request));

        return response()->json(['notices' => $page['notices'], 'mine' => $page['mine'], 'waiting' => $report->waiting($this->me($request))]);
    }

    public function store(Request $request, IncidentDesk $desk, SafetyRules $rules): JsonResponse
    {
        return response()->json(['number' => $this->reportIncident($request, $desk, $rules)->number], 201);
    }

    public function notice(Request $request, string $centre, string $notice, NoticeDesk $desk, SafetyReport $report): JsonResponse
    {
        return response()->json(['notice' => $report->notice($this->noticeFor($request, $notice, $desk), $this->me($request))]);
    }

    public function answer(Request $request, string $centre, string $notice, NoticeDesk $desk, SafetyReport $report): JsonResponse
    {
        $this->answerNotice($request, $notice, $desk);

        return $this->notice($request, $centre, $notice, $desk, $report);
    }
}
