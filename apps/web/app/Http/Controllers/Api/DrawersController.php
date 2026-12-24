<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Access\Ability;
use App\Bills\DrawerReport;
use App\Bills\Drawers;
use App\Http\Controllers\Centre\CentreController as InsideCentre;
use App\Http\Controllers\Centre\FindsDrawers;
use App\Http\Requests\AmountRequest;
use App\Http\Requests\CountRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class DrawersController extends InsideCentre
{
    use FindsDrawers;

    public function index(Request $request, DrawerReport $report): JsonResponse
    {
        $this->allow($request, Ability::SeeBills);

        return response()->json($report->overview($this->me($request), $this->country($request)));
    }

    public function start(AmountRequest $request, Drawers $drawers, DrawerReport $report): JsonResponse
    {
        $this->allow($request, Ability::MakeBills);
        $drawer = $drawers->start($request->cents(), $this->country($request), $this->me($request));

        return $this->shown($request, $drawer->id, $report, 201);
    }

    public function show(Request $request, string $centre, string $drawer, DrawerReport $report): JsonResponse
    {
        return $this->shown($request, $drawer, $report);
    }

    public function move(AmountRequest $request, string $centre, string $drawer, Drawers $drawers, DrawerReport $report): JsonResponse
    {
        $this->allow($request, Ability::MakeBills);
        $drawers->move($this->drawer($request, $drawer), $request->cents(), $request->string('reason')->squish()->toString(), $request->string('key')->toString(), $this->country($request), $this->me($request));

        return $this->shown($request, $drawer, $report, 201);
    }

    public function count(CountRequest $request, string $centre, string $drawer, Drawers $drawers, DrawerReport $report): JsonResponse
    {
        $found = $this->mine($request, $drawer);
        $drawers->count($found, $request->pieces(), $request->string('key')->toString(), $this->country($request), $this->me($request));

        return $this->shown($request, $drawer, $report, 201);
    }

    public function explain(Request $request, string $centre, string $drawer, Drawers $drawers, DrawerReport $report): JsonResponse
    {
        $found = $this->mine($request, $drawer);
        $drawers->explain($found, trim($request->validate(['reason' => ['required', 'string', 'max:300']], ['reason.*' => 'Type the reason.'])['reason']), $this->country($request), $this->me($request));

        return $this->shown($request, $drawer, $report);
    }

    public function answer(Request $request, string $centre, string $drawer, Drawers $drawers, DrawerReport $report): JsonResponse
    {
        $this->allow($request, Ability::AgreeToDrawers);
        $data = $request->validate(['yes' => ['required', 'boolean'], 'note' => ['nullable', 'string', 'max:300']], ['note.*' => 'Keep it under 300 letters.']);
        $drawers->answer($this->drawer($request, $drawer), (bool) $data['yes'], $data['note'] ?? null, $this->country($request), $this->me($request));

        return $this->shown($request, $drawer, $report);
    }

    private function shown(Request $request, string $id, DrawerReport $report, int $status = 200): JsonResponse
    {
        return response()->json(['drawer' => $report->full($this->drawer($request, $id), $this->me($request), $this->country($request))], $status);
    }
}
