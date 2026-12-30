<?php

declare(strict_types=1);

namespace App\Http\Controllers\Hq;

use App\Access\HqAbility;
use App\OwnStart\OwnStartPages;
use App\OwnStart\OwnStartRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Doctors who begin alone: who waits for us, and if anybody may begin at all. */
final class OwnStartsController extends HqController
{
    public function index(Request $request, OwnStartPages $pages): Response
    {
        $this->open($request);

        return Inertia::render('hq/OwnStarts', [...$this->frame($request), 'page' => [...$pages->board(), 'maySet' => $this->me($request)->may(HqAbility::ManageSettings)]]);
    }

    public function rules(Request $request, OwnStartRules $rules): RedirectResponse
    {
        $this->open($request);
        $this->allow($request, HqAbility::ManageSettings);
        $said = $request->validate(['open' => ['required', 'boolean'], 'free' => ['required', 'integer', 'min:0', 'max:120'], 'keep' => ['required', 'integer', 'min:7', 'max:90'], 'day' => ['required', 'integer', 'min:1', 'max:1000']],
            ['free.*' => 'Type days from 0 to 120.', 'keep.*' => 'Type days from 7 to 90.', 'day.*' => 'Type a number from 1 to 1000.']);
        $rules->set($request->boolean('open'), (int) $said['free'], (int) $said['keep'], (int) $said['day'], $this->me($request));

        return to_route('hq.own-starts')->with('message', $request->boolean('open')
            ? $this->done('Doctors can begin alone now', $rules->closed() ?? 'The page to join says so at once. Each one is still checked by a person.')
            : $this->done('Closed', 'Who has begun goes on. New ones ask as before.'));
    }

    private function open(Request $request): void
    {
        $this->allow($request, HqAbility::HandleRequests);
        abort_unless(app(OwnStartRules::class)->isThere(), 404);
    }
}
