<?php

declare(strict_types=1);

namespace App\Http\Controllers\Identity;

use App\Http\Controllers\Controller;
use App\Identity\Account;
use App\Identity\Phone;
use App\Identity\SignInCodes;
use App\Identity\TestCode;
use App\Privacy\AccountEvents;
use App\Refusal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

final class SignInController extends Controller
{
    public function show(Request $request): Response
    {
        $phone = $request->session()->get('sign_in_phone');

        return Inertia::render('SignIn', [
            'sentTo' => is_string($phone) ? Phone::from($phone)->masked() : null,
            'minutes' => SignInCodes::MINUTES,
            'testCode' => $request->session()->get('test_code'), 'team' => app(TestCode::class)->isOn(),
        ]);
    }

    public function send(Request $request, SignInCodes $codes): RedirectResponse
    {
        $typed = $request->validate(['phone' => ['required', 'string', 'max:30']], ['phone.required' => 'Type your phone number.'])['phone'];

        try {
            $phone = Phone::from($typed, config()->string('platform.country'));
        } catch (InvalidArgumentException) {
            return back()->withErrors(['phone' => 'Check the number. '.Phone::hint()]);
        }

        // The answer is the same for a known and an unknown number.
        $request->session()->put('sign_in_phone', (string) $phone);

        return to_route('sign-in')->with('test_code', $codes->send($phone, is_string($lang = $request->session()->get('language')) ? $lang : null));
    }

    public function check(Request $request, SignInCodes $codes, AccountEvents $events): RedirectResponse
    {
        $code = $request->validate(['code' => ['required', 'digits:6']], ['code.*' => 'Type the 6 numbers from the message.'])['code'];
        $typed = $request->session()->get('sign_in_phone');

        if (! is_string($typed)) {
            return to_route('sign-in');
        }

        $phone = Phone::from($typed);

        if (! $codes->check($phone, $code)) {
            throw new Refusal('This code is wrong or too old. Check the numbers, or ask for a new code.');
        }

        $account = Account::forPhone($phone);
        $account->verified_at ?? $account->update(['verified_at' => now()]);
        // Chosen on this page a moment ago: that is the newest wish.
        $lang = $request->session()->get('language');
        is_string($lang) && $account->forceFill(['language' => $lang === 'en' ? null : $lang])->save();

        Auth::login($account);
        $request->session()->regenerate();
        $request->session()->forget('sign_in_phone');
        $request->session()->put(['signed_in_at' => now()->getTimestamp(), 'session_round' => $account->refresh()->session_round]);
        $events->add($account, 'sign_in', ['where' => 'the website']);

        // Only a new vendor goes on where they wanted to go. Everybody else chooses a place first.
        return $request->session()->pull('url.intended') === route('sell') ? to_route('sell') : to_route('start');
    }

    public function otherNumber(Request $request): RedirectResponse
    {
        $request->session()->forget('sign_in_phone');

        return to_route('sign-in');
    }

    public function signOut(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        Inertia::clearHistory();

        return to_route('sign-in');
    }
}
