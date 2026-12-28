<?php

declare(strict_types=1);

namespace App\Http\Controllers\Patient;

use App\Country\Country;
use App\Http\Controllers\Controller;
use App\Identity\FrontDoor;
use App\Privacy\Leaving;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Delete the own account on the website. Google asks for a way without the app too. */
final class LeaveController extends Controller
{
    public function show(Request $request, Leaving $leaving, FrontDoor $door): Response
    {
        $account = $this->account($request);

        return Inertia::render('me/Leave', ['on' => $account->leave_on?->copy()->setTimezone(Country::zone())->format('j F Y'), 'why' => $leaving->blocked($account), 'born' => $door->hasLock($account), 'days' => Leaving::DAYS]);
    }

    public function store(Request $request, Leaving $leaving, FrontDoor $door): RedirectResponse
    {
        $account = $this->account($request);
        $said = $request->validate(['born' => [Rule::requiredIf($door->hasLock($account)), 'nullable', 'date_format:Y-m-d'], 'sure' => ['accepted']], ['born.*' => 'Type your birth date.', 'sure.*' => 'Read what happens, then tick the box.']);
        $leaving->ask($account, $said['born'] ?? '');
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        Inertia::clearHistory();

        return to_route('delete-account')->with('message', $this->done('Your account is closed', 'It is erased in '.Leaving::DAYS.' days. To keep it, sign in before that.'));
    }

    public function stay(Request $request, Leaving $leaving): RedirectResponse
    {
        $leaving->keep($this->account($request));

        return to_route('me.privacy')->with('message', $this->done('You keep your account', 'Nothing was deleted. What you shared with doctors was stopped, share it again if you want.'));
    }
}
