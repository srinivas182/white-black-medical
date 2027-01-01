<?php

declare(strict_types=1);

namespace App\Http\Controllers\Identity;

use App\Demo\DemoPeople;
use App\Http\Controllers\Controller;
use App\Identity\Account;
use App\Identity\Email;
use App\Identity\EmailDoor;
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
        $email = $request->session()->get('sign_in_email');

        return Inertia::render('SignIn', [
            'sentTo' => is_string($phone) ? Phone::from($phone)->masked() : (is_string($email) ? Email::from($email)->masked() : null), 'email' => is_string($email),
            'minutes' => SignInCodes::MINUTES,
            'testCode' => $request->session()->get('test_code'), 'team' => app(TestCode::class)->isOn(), 'byEmail' => app(EmailDoor::class)->isOn(),
            'password' => $this->waiting($request) !== null,
            // A test system says which made-up people are there. Nobody gets in without the code of the team.
            'people' => fn () => app(DemoPeople::class)->forSignIn(),
        ]);
    }

    public function send(Request $request, SignInCodes $codes, EmailDoor $door): RedirectResponse
    {
        $request->session()->forget('sign_in_waits');

        if ($request->filled('email')) {
            return $this->byEmail($request, $door);
        }

        $typed = $request->validate(['phone' => ['required', 'string', 'max:30']], ['phone.required' => 'Type your phone number.'])['phone'];

        try {
            $phone = Phone::from($typed, config()->string('platform.country'));
        } catch (InvalidArgumentException) {
            return back()->withErrors(['phone' => 'Check the number. '.Phone::hint()]);
        }

        // The answer is the same for a known and an unknown number.
        $request->session()->forget('sign_in_email');
        $request->session()->put('sign_in_phone', (string) $phone);

        return to_route('sign-in')->with('test_code', $codes->send($phone, is_string($lang = $request->session()->get('language')) ? $lang : null));
    }

    private function byEmail(Request $request, EmailDoor $door): RedirectResponse
    {
        try {
            $email = Email::from($request->validate(['email' => ['string', 'max:190']])['email']);
        } catch (InvalidArgumentException) {
            return back()->withErrors(['email' => 'Check the email address, for example name@example.com.']);
        }

        $door->isOn() || throw new Refusal('We cannot send emails yet. Sign in with your phone number.');
        $request->session()->forget('sign_in_phone');
        $request->session()->put('sign_in_email', (string) $email);

        return to_route('sign-in')->with('test_code', $door->send($email, is_string($lang = $request->session()->get('language')) ? $lang : null));
    }

    public function check(Request $request, SignInCodes $codes, AccountEvents $events, EmailDoor $door): RedirectResponse
    {
        $code = $request->validate(['code' => ['required', 'digits:6']], ['code.*' => 'Type the 6 numbers from the message.'])['code'];
        $typed = $request->session()->get('sign_in_phone');
        $email = $request->session()->get('sign_in_email');

        if (! is_string($typed) && ! is_string($email)) {
            return to_route('sign-in');
        }

        $account = is_string($typed) ? ($codes->check($phone = Phone::from($typed), $code) ? Account::forPhone($phone) : null) : $door->enter(Email::from((string) $email), $code);

        if ($account === null) {
            throw new Refusal('This code is wrong or too old. Check the numbers, or ask for a new code.');
        }

        if (app(TestCode::class)->wantsPassword(Phone::from($account->phone))) {
            $request->session()->put('sign_in_waits', ['id' => $account->id, 'until' => now()->addMinutes(SignInCodes::MINUTES)->getTimestamp()]);

            return to_route('sign-in');
        }

        return $this->enter($request, $account, $events);
    }

    /** The third thing on a test system: after the number and the code. */
    public function password(Request $request, AccountEvents $events, TestCode $test): RedirectResponse
    {
        $typed = $request->validate(['password' => ['required', 'string', 'max:200']], ['password.*' => 'Type the password.'])['password'];
        $account = $this->waiting($request);

        if ($account === null) {
            return to_route('sign-in');
        }

        if (! $test->passwordFits($typed)) {
            throw new Refusal('This password is wrong. Capital letters count.');
        }

        return $this->enter($request, $account, $events);
    }

    private function waiting(Request $request): ?Account
    {
        $waits = $request->session()->get('sign_in_waits');

        return is_array($waits) && ($waits['until'] ?? 0) > now()->getTimestamp() ? Account::query()->whereKey($waits['id'] ?? '')->first() : null;
    }

    private function enter(Request $request, Account $account, AccountEvents $events): RedirectResponse
    {
        $account->verified_at ?? $account->update(['verified_at' => now()]);
        // Chosen on this page a moment ago: that is the newest wish.
        $lang = $request->session()->get('language');
        is_string($lang) && $account->forceFill(['language' => $lang === 'en' ? null : $lang])->save();

        Auth::login($account);
        $request->session()->regenerate();
        $request->session()->forget(['sign_in_phone', 'sign_in_email', 'sign_in_waits']);
        $request->session()->put(['signed_in_at' => now()->getTimestamp(), 'session_round' => $account->refresh()->session_round]);
        $events->add($account, 'sign_in', ['where' => 'the website']);

        // Only a new vendor goes on where they wanted to go. Everybody else chooses a place first.
        return $request->session()->pull('url.intended') === route('sell') ? to_route('sell') : to_route('start');
    }

    public function otherNumber(Request $request): RedirectResponse
    {
        $request->session()->forget(['sign_in_phone', 'sign_in_email', 'sign_in_waits']);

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
