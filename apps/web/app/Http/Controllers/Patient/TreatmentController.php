<?php

declare(strict_types=1);

namespace App\Http\Controllers\Patient;

use App\Http\Controllers\Controller;
use App\Specialists\MyTreatment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Plans with a price, glasses and exercises, for the patient. Website and app. */
final class TreatmentController extends Controller
{
    public function index(Request $request, MyTreatment $mine): Response
    {
        return Inertia::render('me/Treatment', ['mine' => $mine->page($this->account($request))]);
    }

    public function list(Request $request, MyTreatment $mine): JsonResponse
    {
        return response()->json(['mine' => $mine->page($this->account($request))])->header('Cache-Control', 'no-store, private');
    }

    public function answer(Request $request, MyTreatment $mine): RedirectResponse|JsonResponse
    {
        $said = $request->validate(['yes' => ['required', 'boolean'], 'total' => ['required', 'integer']]);
        $mine->answer($this->account($request), $this->named($request, 'link'), $this->named($request, 'plan'), $request->boolean('yes'), (int) $said['total']);

        return $request->is('api/*') ? $this->list($request, $mine) : to_route('me.treatment')->with('message', $request->boolean('yes') ? $this->done('You said yes', 'The centre sees it. Book the first visit when it suits you.') : $this->done('You said no', 'That is fine. Ask your dentist when you have questions.'));
    }

    public function wish(Request $request, MyTreatment $mine): RedirectResponse|JsonResponse
    {
        $said = $request->validate(['words' => ['required', 'string', 'min:3', 'max:200']], ['words.*' => 'Write when it suits you.']);
        $mine->wish($this->account($request), $this->named($request, 'link'), $this->named($request, 'pickup'), str($said['words'])->squish()->toString());

        return $request->is('api/*') ? $this->list($request, $mine) : to_route('me.treatment')->with('message', $this->done('Your centre sees it', 'The visit stays as it is until they have answered.'));
    }

    public function tick(Request $request, MyTreatment $mine): RedirectResponse|JsonResponse
    {
        $said = $request->validate(['exercise' => ['required', 'uuid'], 'day' => ['required', 'date_format:Y-m-d'], 'state' => ['required', Rule::in(['done', 'part', 'not'])], 'pain' => ['nullable', 'integer', 'between:0,10'], 'note' => ['nullable', 'string', 'max:300'], 'key' => ['required', 'uuid'], 'at' => ['nullable', 'date']], ['note.*' => 'Use at most 300 letters.']);
        $mine->tick($this->account($request), $this->named($request, 'link'), $this->named($request, 'plan'), ['exercise' => $said['exercise'], 'day' => $said['day'], 'state' => $said['state'], 'pain' => isset($said['pain']) ? (int) $said['pain'] : null, 'note' => str($said['note'] ?? '')->squish()->toString(), 'key' => $said['key'], 'at' => isset($said['at']) ? Carbon::parse($said['at']) : now()]);

        return $request->is('api/*') ? $this->list($request, $mine) : back(fallback: route('me.treatment'));
    }
}
