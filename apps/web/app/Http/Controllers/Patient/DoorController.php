<?php

declare(strict_types=1);

namespace App\Http\Controllers\Patient;

use App\Http\Controllers\Controller;
use App\Http\Middleware\KnowThePerson;
use App\Identity\FrontDoor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Asks for the birth date once per sign-in. */
final class DoorController extends Controller
{
    public function show(Request $request, FrontDoor $door): Response|RedirectResponse
    {
        $account = $this->account($request);

        if (! $door->hasLock($account) || KnowThePerson::isOpen($request, $account)) {
            return to_route('me');
        }

        return Inertia::render('me/Door', ['own' => $door->asksForOwn($account)]);
    }

    public function open(Request $request, FrontDoor $door): RedirectResponse
    {
        $date = $request->validate(['birth_date' => ['required', 'date_format:Y-m-d']], ['birth_date.*' => 'Type the day, month and year.'])['birth_date'];
        $account = $this->account($request);
        $door->open($account, $date);
        KnowThePerson::markOpen($request, $account);

        return redirect()->intended(route('me'));
    }
}
