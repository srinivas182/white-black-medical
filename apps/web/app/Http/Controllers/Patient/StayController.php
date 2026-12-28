<?php

declare(strict_types=1);

namespace App\Http\Controllers\Patient;

use App\Http\Controllers\Controller;
use App\Wards\MyStays;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Prepare at home for a stay in a hospital. For the website and for the app. */
final class StayController extends Controller
{
    public function index(Request $request): Response|JsonResponse
    {
        $page = app(MyStays::class)->page($this->account($request));

        return $request->is('api/*') ? response()->json($page) : Inertia::render('me/Stay', ['page' => $page]);
    }

    public function fill(Request $request): RedirectResponse|JsonResponse
    {
        $words = fn (int $most): array => ['nullable', 'string', "max:{$most}"];
        $said = $request->validate([
            'medicines' => $words(1000), 'allergies' => $words(1000), 'more' => $words(1000), 'callName' => ['required', 'string', 'max:80'], 'callPhone' => ['required', 'string', 'max:30', 'regex:/^[0-9+() .-]{6,30}$/'], 'callWho' => $words(40), 'food' => $words(200), 'help' => $words(300),
        ], ['callName.*' => 'Write whom the hospital can call.', 'callPhone.*' => 'Write a phone number for this person.', 'medicines.*' => 'This is too long.', 'allergies.*' => 'This is too long.', 'more.*' => 'This is too long.']);
        $of = fn (string $key): string => trim((string) ($said[$key] ?? ''));
        app(MyStays::class)->fill($this->account($request), $this->named($request, 'link'), $this->named($request, 'coming'), ['medicines' => $of('medicines'), 'allergies' => $of('allergies'), 'more' => $of('more')], ['callName' => $of('callName'), 'callPhone' => $of('callPhone'), 'callWho' => $of('callWho'), 'food' => $of('food'), 'help' => $of('help')]);

        return $this->back($request, 'The hospital can read it now', 'You can change it until the day comes.');
    }

    public function answer(Request $request): RedirectResponse|JsonResponse
    {
        $said = $request->validate(['yes' => ['required', 'boolean']]);
        app(MyStays::class)->answer($this->account($request), $this->named($request, 'link'), $this->named($request, 'coming'), $this->named($request, 'sheet'), (bool) $said['yes']);

        return $this->back($request, $said['yes'] ? 'You said yes' : 'You said no', 'You can change your answer until the day comes.');
    }

    public function packed(Request $request): RedirectResponse|JsonResponse
    {
        $said = $request->validate(['things' => ['present', 'array', 'max:60'], 'things.*' => ['uuid']]);
        app(MyStays::class)->packed($this->account($request), $this->named($request, 'link'), $this->named($request, 'coming'), array_values($said['things']));

        return $request->is('api/*') ? $this->list($request) : back();
    }

    private function list(Request $request): JsonResponse
    {
        return response()->json(app(MyStays::class)->page($this->account($request)));
    }

    private function back(Request $request, string $title, string $text): RedirectResponse|JsonResponse
    {
        return $request->is('api/*') ? $this->list($request) : to_route('me.stay')->with('message', $this->done($title, $text));
    }
}
