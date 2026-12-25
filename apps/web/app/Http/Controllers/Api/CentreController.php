<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Access\Ability;
use App\Bills\IncomeReport;
use App\Centres\CentreHome;
use App\Country\Country;
use App\Http\Controllers\Centre\CentreController as InsideCentre;
use App\Prices\Payer;
use App\Prices\PriceList;
use App\Prices\Service;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class CentreController extends InsideCentre
{
    /** Also used for "arrive": the door has then written the visit in the log. */
    public function home(Request $request, CentreHome $home): JsonResponse
    {
        return response()->json([...$this->frame($request), ...$home->numbers($this->me($request), $this->centre($request))]);
    }

    public function income(Request $request, IncomeReport $report): JsonResponse
    {
        $this->allow($request, Ability::SeeIncome);
        $period = $request->validate(['period' => ['nullable', Rule::in(['day', 'week', 'month'])]])['period'] ?? 'day';

        return response()->json($report->page(Country::of($this->centre($request)->country), $period));
    }

    public function prices(Request $request): JsonResponse
    {
        $list = PriceList::load();
        $today = Country::of($this->centre($request)->country)->today()->toDateString();

        return response()->json(['services' => Service::query()->where('offered', true)->orderBy('name')->get()->map(fn (Service $s): array => [
            'id' => $s->id, 'name' => $s->name, 'kind' => $s->kind, 'minutes' => $s->minutes,
            'cash' => $list->on($today, $s->id, Payer::Cash), 'medicalAid' => $list->on($today, $s->id, Payer::MedicalAid),
        ])->all()]);
    }
}
