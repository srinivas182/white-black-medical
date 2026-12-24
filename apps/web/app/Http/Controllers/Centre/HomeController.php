<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Activity\ActivityReport;
use App\Centres\StaffMember;
use App\Prices\ServicePrice;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class HomeController extends CentreController
{
    public function __invoke(Request $request, ActivityReport $report): Response
    {
        $frame = $this->frame($request);
        $team = StaffMember::query()->get(['id', 'centre_id', 'roles', 'status']);
        $working = $team->where('status', 'active');

        return Inertia::render('centre/Home', [
            ...$frame,
            'team' => ['active' => $working->count(), 'invited' => $team->where('status', 'invited')->count()],
            'roles' => $working->flatMap(fn (StaffMember $m): array => $m->roles)->countBy()
                ->map(fn (int $n, string $key): array => ['name' => $this->roles->title($key), 'value' => $n])->sortByDesc('value')->values()->all(),
            'hasPrices' => ServicePrice::query()->exists(),
            'week' => $frame['can']['activity'] ? $report->perDay(7) : null,
            'latest' => $frame['can']['activity'] ? $report->latest(5) : [],
        ]);
    }
}
