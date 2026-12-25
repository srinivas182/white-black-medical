<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ShareRequest;
use App\Sharing\ShareReport;
use App\Sharing\Sharing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Sharing in the patient app. */
final class ShareController extends Controller
{
    public function index(Request $request, ShareReport $report): JsonResponse
    {
        return response()->json($report->mine($this->account($request)));
    }

    public function store(ShareRequest $request, ShareReport $report, Sharing $sharing): JsonResponse
    {
        ['code' => $code] = $sharing->yes($this->account($request), ...$request->yes());

        return response()->json([...$report->mine($this->account($request)), 'code' => $code], 201);
    }

    public function no(Request $request, string $share, ShareReport $report, Sharing $sharing): JsonResponse
    {
        $sharing->no($this->account($request), $share);

        return $this->index($request, $report);
    }

    public function stop(Request $request, string $share, ShareReport $report, Sharing $sharing): JsonResponse
    {
        $sharing->stop($this->account($request), $share);

        return $this->index($request, $report);
    }
}
