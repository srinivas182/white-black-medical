<?php

declare(strict_types=1);

namespace App\Http\Controllers\Patient;

use App\Exchange\ExchangeReport;
use App\Exchange\ExchangeRules;
use App\Exchange\MySystems;
use App\Http\Controllers\Controller;
use App\Inspections\InspectionReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Other computer systems that want to read about the patient. For the website and for the app. */
final class SystemsController extends Controller
{
    public function index(Request $request): Response|JsonResponse
    {
        $page = $this->page($request);

        return $request->is('api/*') ? response()->json($page) : Inertia::render('me/Systems', ['page' => $page]);
    }

    public function yes(Request $request): RedirectResponse|JsonResponse
    {
        $kinds = $request->validate(['kinds' => ['required', 'array', 'min:1'], 'kinds.*' => ['distinct', Rule::in(array_keys(app(ExchangeRules::class)->kinds))]], ['kinds.*' => 'Choose at least one.'])['kinds'];
        app(MySystems::class)->yes($this->account($request), $this->named($request, 'link'), $this->named($request, 'system'), array_values($kinds));

        return $this->back($request, 'You said yes', 'You can stop it here at any time.');
    }

    public function stop(Request $request): RedirectResponse|JsonResponse
    {
        app(MySystems::class)->stop($this->account($request), $this->named($request, 'link'), $this->named($request, 'system'));

        return $this->back($request, 'It is stopped', 'They read nothing more here. What they have read already stays with them.');
    }

    /** @return array<string, mixed> Also inspectors who could read parts of a file */
    private function page(Request $request): array
    {
        return [...app(ExchangeReport::class)->mine($this->account($request)), 'inspectors' => app(InspectionReport::class)->mine($this->account($request))['rows']];
    }

    private function back(Request $request, string $title, string $text): RedirectResponse|JsonResponse
    {
        return $request->is('api/*') ? response()->json($this->page($request)) : to_route('me.systems')->with('message', $this->done($title, $text));
    }
}
