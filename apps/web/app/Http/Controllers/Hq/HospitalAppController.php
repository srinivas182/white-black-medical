<?php

declare(strict_types=1);

namespace App\Http\Controllers\Hq;

use App\Access\HqAbility;
use App\HospitalApp\AppDesk;
use App\HospitalApp\AppPages;
use App\HospitalApp\AppRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** How patients of all hospitals get along with the app, and what we made better. */
final class HospitalAppController extends HqController
{
    public function index(Request $request, AppPages $pages): Response
    {
        $this->open($request);

        return Inertia::render('hq/HospitalApp', [...$this->frame($request), 'board' => $pages->hq($this->me($request)->may(HqAbility::HandleUpdates))]);
    }

    public function store(Request $request, AppRules $rules, AppDesk $desk): RedirectResponse
    {
        $this->allow($request, HqAbility::HandleUpdates);
        $said = $request->validate(['part' => ['required', Rule::in([...array_keys($rules->steps), ...array_keys($rules->asks)])], 'words' => ['required', 'string', 'min:10', 'max:'.$rules->number('letters')], 'key' => ['required', 'uuid']], ['part.*' => 'Choose the part.', 'words.*' => 'Write what is better now, 10 to '.$rules->number('letters').' letters.']);
        $desk->change($said['key'], $said['part'], str($said['words'])->squish()->toString(), $this->me($request));

        return back()->with('message', $this->done('Written down', 'In some weeks you see here if fewer people stop.'));
    }

    private function open(Request $request): void
    {
        $me = $this->me($request);
        abort_unless($me->may(HqAbility::HandleUpdates) || $me->may(HqAbility::CheckWords), 403);
    }
}
