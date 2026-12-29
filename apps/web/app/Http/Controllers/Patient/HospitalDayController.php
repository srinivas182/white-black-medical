<?php

declare(strict_types=1);

namespace App\Http\Controllers\Patient;

use App\HospitalDay\MyHospitalDay;
use App\Http\Controllers\Controller;
use App\Wards\WardRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** My day in hospital: what comes next, meals, needs and questions. For the website and for the app. */
final class HospitalDayController extends Controller
{
    public function index(Request $request): Response|JsonResponse
    {
        $page = app(MyHospitalDay::class)->page($this->account($request));

        return $request->is('api/*') ? response()->json($page) : Inertia::render('me/HospitalDay', ['page' => $page]);
    }

    public function need(Request $request, WardRules $rules): RedirectResponse|JsonResponse
    {
        $said = $request->validate(['kind' => ['required', Rule::in(array_keys($rules->day['needs']))], 'words' => ['nullable', 'string', 'max:200'], 'key' => ['required', 'uuid']], ['kind.*' => 'Choose what you need.', 'words.*' => 'At most 200 letters.']);
        app(MyHospitalDay::class)->need($this->account($request), $this->named($request, 'link'), $this->named($request, 'stay'), $said['kind'], $this->plain($said['words'] ?? '') ?: null, $said['key']);

        return $this->back($request, 'The ward sees it now', 'It is not the bell. If it cannot wait, press the bell.');
    }

    public function needBack(Request $request): RedirectResponse|JsonResponse
    {
        app(MyHospitalDay::class)->back($this->account($request), $this->named($request, 'link'), $this->named($request, 'stay'), $this->named($request, 'patientneed'));

        return $this->back($request, 'Taken back', 'Nobody comes for this now.');
    }

    public function ask(Request $request): RedirectResponse|JsonResponse
    {
        $said = $request->validate(['words' => ['required', 'string', 'min:3', 'max:400'], 'key' => ['required', 'uuid']], ['words.*' => 'Write your question, 3 to 400 letters.']);
        app(MyHospitalDay::class)->ask($this->account($request), $this->named($request, 'link'), $this->named($request, 'stay'), $this->plain($said['words']), $said['key']);

        return $this->back($request, 'Your question is there', 'The doctor sees it before the round.');
    }

    public function unask(Request $request): RedirectResponse|JsonResponse
    {
        app(MyHospitalDay::class)->unask($this->account($request), $this->named($request, 'link'), $this->named($request, 'stay'), $this->named($request, 'roundquestion'));

        return $this->back($request, 'Taken back', 'The doctor does not see this question any more.');
    }

    public function choose(Request $request): RedirectResponse|JsonResponse
    {
        $said = $request->validate(['day' => ['required', 'date_format:Y-m-d'], 'meal' => ['required', 'uuid'], 'dish' => ['nullable', 'uuid'], 'key' => ['required', 'uuid']], ['dish.*' => 'Choose a meal.', 'meal.*' => 'Choose a meal.', 'day.*' => 'Choose a day.']);
        app(MyHospitalDay::class)->choose($this->account($request), $this->named($request, 'link'), $this->named($request, 'stay'), ['day' => $said['day'], 'meal' => $said['meal'], 'dish' => $said['dish'] ?? null, 'key' => $said['key']]);

        return $this->back($request, 'Your choice is written down', 'You can change it until the kitchen begins.');
    }

    private function plain(string $words): string
    {
        return str($words)->squish()->toString();
    }

    private function back(Request $request, string $title, string $text): RedirectResponse|JsonResponse
    {
        return $request->is('api/*') ? response()->json(app(MyHospitalDay::class)->page($this->account($request))) : to_route('me.day')->with('message', $this->done($title, $text));
    }
}
