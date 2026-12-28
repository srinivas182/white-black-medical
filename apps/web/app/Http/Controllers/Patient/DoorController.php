<?php

declare(strict_types=1);

namespace App\Http\Controllers\Patient;

use App\Booking\DoorCode;
use App\Country\Country;
use App\Http\Controllers\Controller;
use App\Http\Middleware\KnowThePerson;
use App\Identity\Account;
use App\Identity\FrontDoor;
use App\Identity\NewOwner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Asks for the birth date once per sign-in. */
final class DoorController extends Controller
{
    public function show(Request $request, FrontDoor $door, NewOwner $owner): Response|RedirectResponse
    {
        $account = $this->account($request);

        if (! $door->hasLock($account) || KnowThePerson::isOpen($request, $account)) {
            return to_route('me');
        }

        return Inertia::render('me/Door', ['own' => $door->asksForOwn($account), 'newOwner' => $this->newOwner($account, $owner)]);
    }

    public function open(Request $request, FrontDoor $door): RedirectResponse
    {
        $date = $request->validate(['birth_date' => ['required', 'date_format:Y-m-d']], ['birth_date.*' => 'Type the day, month and year.'])['birth_date'];
        $account = $this->account($request);
        $door->open($account, $date);
        KnowThePerson::markOpen($request, $account);

        return redirect()->intended(route('me'));
    }

    /** The desk of a centre has looked at the ID. */
    public function code(Request $request, DoorCode $door): RedirectResponse
    {
        $code = $request->validate(['code' => ['required', 'string', 'max:20']], ['code.*' => 'Type the 8 numbers from the desk.'])['code'];
        $account = $this->account($request);
        DB::transaction(fn () => $door->open($account, $code));
        KnowThePerson::markOpen($request, $account);

        return to_route('me')->with('message', $this->done('The door is open', 'Your birth date is now the same as in your file.'));
    }

    /** @return ?array{day: string, ready: bool} */
    private function newOwner(Account $account, NewOwner $owner): ?array
    {
        $from = $owner->from($account);

        return $from === null ? null : ['day' => $from->copy()->setTimezone(Country::zone())->format('Y-m-d'), 'ready' => $from->isPast()];
    }

    public function claim(Request $request, NewOwner $owner): RedirectResponse
    {
        $owner->ask($this->account($request));

        return to_route('me.door')->with('message', $this->done('We wait 7 days', 'If nobody else uses this number until then, you can start with your own empty page.'));
    }

    public function fresh(Request $request, NewOwner $owner): RedirectResponse
    {
        DB::transaction(fn () => $owner->start($this->account($request)));
        Auth::logout();
        $request->session()->invalidate();
        Inertia::clearHistory();

        return to_route('sign-in')->with('message', $this->done('The number is yours', 'Sign in once more. Your page is empty now.'));
    }
}
