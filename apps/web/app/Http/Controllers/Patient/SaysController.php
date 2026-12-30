<?php

declare(strict_types=1);

namespace App\Http\Controllers\Patient;

use App\FamilySays\MySays;
use App\FamilySays\SayRules;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Tell a centre how it was. For the website and for the app. */
final class SaysController extends Controller
{
    public function index(Request $request, MySays $says): Response|JsonResponse
    {
        $page = $says->page($this->account($request));

        return $request->is('api/*') ? response()->json($page) : Inertia::render('me/Says', ['page' => $page]);
    }

    public function store(Request $request, MySays $says, SayRules $rules): RedirectResponse|JsonResponse
    {
        $said = $request->validate(['link' => ['required', 'uuid'], 'about' => ['required', Rule::in(array_keys($rules->subjects))], 'hard' => ['required', 'integer', 'between:1,3'], 'words' => ['required', 'string', 'min:3', 'max:'.$rules->number('letters')], 'named' => ['boolean'], 'key' => ['required', 'uuid']],
            ['link.*' => 'Choose where it was.', 'about.*' => 'Choose what it was about.', 'hard.*' => 'Choose how it was.', 'words.*' => 'Write a few words, up to 1000 letters.']);
        $says->tell($this->account($request), ['link' => $said['link'], 'about' => $said['about'], 'hard' => (int) $said['hard'], 'words' => trim($said['words']), 'named' => $request->boolean('named'), 'key' => $said['key']]);

        return $request->is('api/*') ? response()->json($says->page($this->account($request))) : to_route('me.says')->with('message', $this->done('Thank you for telling us', 'Somebody at the centre reads it. The answer comes here.'));
    }
}
