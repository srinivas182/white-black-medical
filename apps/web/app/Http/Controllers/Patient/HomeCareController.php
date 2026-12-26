<?php

declare(strict_types=1);

namespace App\Http\Controllers\Patient;

use App\HomeCare\HomeCare;
use App\Http\Controllers\Controller;
use App\Http\Requests\HomeListRequest;
use App\Programmes\ProgrammeReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** What comes next in a care programme, and lists for somebody who helps at home. Website and app. */
final class HomeCareController extends Controller
{
    public function care(Request $request, ProgrammeReport $report, HomeCare $home): Response
    {
        return Inertia::render('me/Care', ['plans' => $report->mine($this->account($request)), 'may' => $home->mayGive($this->account($request))]);
    }

    public function careInApp(Request $request, ProgrammeReport $report): JsonResponse
    {
        return response()->json(['plans' => $report->mine($this->account($request))])->header('Cache-Control', 'no-store, private');
    }

    public function index(Request $request, HomeCare $home): Response
    {
        return Inertia::render('me/HomeCare', ['home' => $home->page($this->account($request))]);
    }

    public function list(Request $request, HomeCare $home): JsonResponse
    {
        return response()->json(['home' => $home->page($this->account($request))])->header('Cache-Control', 'no-store, private');
    }

    public function store(HomeListRequest $request, HomeCare $home): RedirectResponse|JsonResponse
    {
        $made = $home->give($this->account($request), $request->string('person')->toString(), $request->helper(), $request->whom(), $request->until(), $request->tasks(), $request->boolean('asked'));

        return $this->answer($request, $home, 'The list is ready', "{$made->helper['name']} gets a message, and has to say yes first.");
    }

    public function update(HomeListRequest $request, string $help, HomeCare $home): RedirectResponse|JsonResponse
    {
        $home->change($this->account($request), $help, $request->until(), $request->tasks());

        return $this->answer($request, $home, 'The list is changed', 'It counts from now on.');
    }

    public function yes(Request $request, string $help, HomeCare $home): RedirectResponse|JsonResponse
    {
        $home->answer($this->account($request), $help, true);

        return $this->answer($request, $home, 'Thank you for helping', 'Here is the list of today.');
    }

    public function no(Request $request, string $help, HomeCare $home): RedirectResponse|JsonResponse
    {
        $home->answer($this->account($request), $help, false);

        return $this->answer($request, $home, 'You said no', 'The family sees it. You see nothing of them.');
    }

    public function stop(Request $request, string $help, HomeCare $home): RedirectResponse|JsonResponse
    {
        $home->stop($this->account($request), $help);

        return $this->answer($request, $home, 'The list is closed', 'From this moment nobody but the family sees it.');
    }

    public function tick(Request $request, string $help, HomeCare $home): RedirectResponse|JsonResponse
    {
        $said = $request->validate(['task' => ['required', 'uuid'], 'day' => ['required', 'date_format:Y-m-d'], 'time' => ['required', Rule::in(HomeListRequest::TIMES)], 'state' => ['required', Rule::in(['done', 'not'])], 'note' => ['nullable', 'string', 'max:300'], 'key' => ['required', 'uuid'], 'at' => ['nullable', 'date']], ['note.*' => 'Use at most 300 letters.']);
        $home->tick($this->account($request), $help, $said['task'], $said['day'], $said['time'], $said['state'], str($said['note'] ?? '')->squish()->toString(), $said['key'], isset($said['at']) ? Carbon::parse($said['at']) : now());

        return $request->is('api/*') ? $this->list($request, $home) : back(fallback: route('me.home'));
    }

    private function answer(Request $request, HomeCare $home, string $title, string $text): RedirectResponse|JsonResponse
    {
        return $request->is('api/*') ? $this->list($request, $home) : to_route('me.home')->with('message', $this->done($title, $text));
    }
}
