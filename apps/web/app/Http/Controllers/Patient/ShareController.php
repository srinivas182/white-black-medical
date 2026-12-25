<?php

declare(strict_types=1);

namespace App\Http\Controllers\Patient;

use App\Http\Controllers\Controller;
use App\Http\Requests\ShareRequest;
use App\Sharing\ShareReport;
use App\Sharing\Sharing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The patient shares the passport. */
final class ShareController extends Controller
{
    public function index(Request $request, ShareReport $report): Response
    {
        return Inertia::render('me/Share', [...$report->mine($this->account($request)), 'code' => $request->session()->get('share_code')]);
    }

    public function store(ShareRequest $request, Sharing $sharing): RedirectResponse
    {
        return to_route('me.share')->with('share_code', $sharing->yes($this->account($request), ...$request->yes())['code']);
    }

    public function no(Request $request, string $share, Sharing $sharing): RedirectResponse
    {
        $sharing->no($this->account($request), $share);

        return to_route('me.share')->with('message', $this->done('You said no', 'The centre sees nothing. Your care stays the same.'));
    }

    public function stop(Request $request, string $share, Sharing $sharing): RedirectResponse
    {
        $sharing->stop($this->account($request), $share);

        return to_route('me.share')->with('message', $this->done('It is stopped', 'The centre sees nothing of it any more. What a doctor wrote down stays with the doctor.'));
    }
}
