<?php

declare(strict_types=1);

namespace App\Http\Controllers\Identity;

use App\Demo\DemoPeople;
use App\Http\Controllers\Controller;
use App\Identity\Account;
use App\Identity\Email;
use App\Identity\EmailDoor;
use App\Identity\OwnDevices;
use App\Identity\Passkeys;
use App\Identity\Passwords;
use App\Identity\Phone;
use App\Identity\Proof;
use App\Identity\Proofs;
use App\Identity\SecondStep;
use App\Identity\SignInCodes;
use App\Identity\TestCode;
use App\Privacy\AccountEvents;
use App\Refusal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/**
 * Phone or email, then the password, then a code or the app. Or a code from the start, or fingerprint and face.
 * The same on a test system and on the live one. What is enough for whom stands in App\Identity\Proofs.
 *
 * Until somebody is inside, the session knows: sign_in_phone or sign_in_email, sign_in_step (password or code),
 * and after the first proof sign_in_waits with the account and what it still needs.
 */
final class SignInController extends Controller
{
    public function show(Request $request, EmailDoor $door, TestCode $test): Response
    {
        $phone = $request->session()->get('sign_in_phone');
        $email = $request->session()->get('sign_in_email');
        $waits = $this->waits($request);

        return Inertia::render('SignIn', [
            'sentTo' => is_string($phone) ? Phone::from($phone)->masked() : (is_string($email) ? Email::from($email)->masked() : null), 'email' => is_string($email),
            'step' => $waits['needs'] ?? $request->session()->get('sign_in_step', 'code'),
            // After the password: may this device be remembered, and is there an app beside the code?
            'after' => $waits !== null && $waits['needs'] !== 'password' ? ['works' => OwnDevices::works($waits['account']), 'app' => app(SecondStep::class)->isReady($waits['account'])] : null,
            'minutes' => SignInCodes::MINUTES,
            'testCode' => $request->session()->get('test_code'), 'team' => $test->isOn(), 'byEmail' => $door->isOn(),
            // A test system says which made-up people are there. Nobody gets in without the password and the code of the team.
            'people' => fn () => app(DemoPeople::class)->forSignIn(),
        ]);
    }

    /** Who is it? With way=password no code is sent yet: that costs money and time. */
    public function send(Request $request): RedirectResponse
    {
        $data = $request->validate(['phone' => ['required_without:email', 'nullable', 'string', 'max:30'], 'email' => ['nullable', 'string', 'max:190'], 'way' => ['nullable', 'in:password,code']], ['phone.*' => 'Type your phone number.', 'email.*' => 'Check the email address, for example name@example.com.']);
        $request->session()->forget(['sign_in_waits', 'sign_in_phone', 'sign_in_email']);

        if (($data['email'] ?? '') !== '') {
            try {
                $email = Email::from($data['email']);
            } catch (InvalidArgumentException) {
                return back()->withErrors(['email' => 'Check the email address, for example name@example.com.']);
            }

            app(EmailDoor::class)->isOn() || throw new Refusal('We cannot send emails yet. Sign in with your phone number.');
            $request->session()->put('sign_in_email', (string) $email);
        } else {
            try {
                $phone = Phone::from($data['phone'] ?? '', config()->string('platform.country'));
            } catch (InvalidArgumentException) {
                return back()->withErrors(['phone' => 'Check the number. '.Phone::hint()]);
            }

            $request->session()->put('sign_in_phone', (string) $phone);
        }

        // The answer is the same for a known and an unknown number.
        if (($data['way'] ?? 'code') === 'password') {
            $request->session()->put('sign_in_step', 'password');

            return to_route('sign-in');
        }

        return $this->code($request);
    }

    /** A code in place of the password, for the first time or when it is forgotten. Or the code after the password. */
    public function code(Request $request): RedirectResponse
    {
        $waits = $this->waits($request);

        if ($waits !== null && $waits['needs'] !== 'password') {
            $this->wait($request, $waits['account'], $waits['proofs'], 'code');
        }

        $request->session()->put('sign_in_step', 'code');
        $shown = $this->bring($request);

        return $shown === false ? to_route('sign-in') : to_route('sign-in')->with('test_code', $shown);
    }

    public function check(Request $request, AccountEvents $events): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'digits:6'], 'own' => ['boolean']], ['code.*' => 'Type the 6 numbers from the message.']);
        $waits = $this->waits($request);

        if ($waits !== null && $waits['needs'] === 'app') {
            return $this->app($request, $events);
        }

        $account = $this->byCode($request, $data['code']);

        if ($account === false) {
            return to_route('sign-in');
        }

        if ($account === null || ($waits !== null && ! $account->is($waits['account']))) {
            throw new Refusal('This code is wrong or too old. Check the numbers, or ask for a new code.');
        }

        $proofs = [...($waits['proofs'] ?? []), Proof::Code, ...(app(TestCode::class)->isForApp($account) ? [Proof::App] : [])];
        $waits !== null && ($data['own'] ?? false) && app(OwnDevices::class)->remember($request, $account);

        return $this->next($request, $account, $proofs, $events);
    }

    /** The code of the authenticator app, or a recovery code, after the password. */
    public function app(Request $request, AccountEvents $events): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:20'], 'own' => ['boolean']], ['code.*' => 'Type the code from your authenticator app.']);
        $waits = $this->waits($request);

        if ($waits === null || ! in_array(Proof::Password, $waits['proofs'], true)) {
            return to_route('sign-in');
        }

        if (! app(SecondStep::class)->check($waits['account'], $data['code'])) {
            throw new Refusal('The code is not right. Wait for the next one in the app and type it again.');
        }

        ($data['own'] ?? false) && app(OwnDevices::class)->remember($request, $waits['account']);

        return $this->next($request, $waits['account'], [...$waits['proofs'], Proof::App], $events);
    }

    public function password(Request $request, AccountEvents $events, Passwords $passwords): RedirectResponse
    {
        $typed = $request->validate(['password' => ['required', 'string', 'max:200']], ['password.*' => 'Type the password.'])['password'];
        $waits = $this->waits($request);
        $who = $this->who($request);

        if ($who === null) {
            return to_route('sign-in');
        }

        $account = $waits['account'] ?? $this->known($request);

        if (! $passwords->fits($account, $typed, $who) || $account === null) {
            throw new Refusal('This does not fit. Look at the number or the email too. First time here, or forgot the password? Use a code.');
        }

        return $this->next($request, $account, [...($waits['proofs'] ?? []), Proof::Password], $events);
    }

    /** What the browser needs to ask for the finger or the face. */
    public function keyOptions(Request $request, Passkeys $keys): JsonResponse
    {
        return JsonResponse::fromJsonString($keys->ask($request));
    }

    public function key(Request $request, Passkeys $keys, AccountEvents $events): RedirectResponse
    {
        $answer = $request->validate(['answer' => ['required', 'string', 'max:20000']])['answer'];

        return $this->enter($request, $keys->enter($request, $answer), [Proof::Key], $events);
    }

    public function otherNumber(Request $request): RedirectResponse
    {
        $request->session()->forget(['sign_in_phone', 'sign_in_email', 'sign_in_waits', 'sign_in_step']);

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

    /** @param  list<Proof>  $proofs */
    private function next(Request $request, Account $account, array $proofs, AccountEvents $events): RedirectResponse
    {
        $has = fn (Proof $p): bool => in_array($p, $proofs, true);

        if (! $has(Proof::Password)) {
            // On a test system everybody knows the code, so there the password is asked too.
            return app(TestCode::class)->wantsPassword(Phone::from($account->phone)) ? $this->wait($request, $account, $proofs, 'password') : $this->enter($request, $account, $proofs, $events);
        }

        if (count($proofs) === 1) {
            if (app(OwnDevices::class)->knows($request, $account)) {
                return $this->enter($request, $account, [Proof::Password, Proof::Device], $events);
            }

            $byApp = app(SecondStep::class)->isReady($account) && ! app(TestCode::class)->isForApp($account);
            $this->wait($request, $account, $proofs, $byApp ? 'app' : 'code');
            $shown = $byApp ? null : $this->bring($request);

            return to_route('sign-in')->with('test_code', $shown === false ? null : $shown);
        }

        return $this->enter($request, $account, $proofs, $events);
    }

    /** @param  list<Proof>  $proofs */
    private function enter(Request $request, Account $account, array $proofs, AccountEvents $events): RedirectResponse
    {
        $account->verified_at ?? $account->update(['verified_at' => now()]);
        // Chosen on this page a moment ago: that is the newest wish.
        $lang = $request->session()->get('language');
        is_string($lang) && $account->forceFill(['language' => $lang === 'en' ? null : $lang])->save();

        Auth::login($account);
        $request->session()->regenerate();
        $request->session()->forget(['sign_in_phone', 'sign_in_email', 'sign_in_waits', 'sign_in_step', 'proofs', 'strong', 'second_step_at', 'need_strong']);
        $request->session()->put(['signed_in_at' => now()->getTimestamp(), 'session_round' => $account->refresh()->session_round]);
        Proofs::add($request, ...$proofs);
        $events->add($account, 'sign_in', ['where' => 'the website']);

        // Only a new vendor or a new agent goes on where they wanted to go. Everybody else chooses a place first.
        $wish = $request->session()->pull('url.intended');

        return to_route(match ($wish) {
            route('sell') => 'sell', route('agent.begin') => 'agent.begin', default => 'start'
        });
    }

    /** @return ?string The code, only when a test screen may show it. False: nobody has said who it is */
    private function bring(Request $request): string|false|null
    {
        $phone = $request->session()->get('sign_in_phone');
        $email = $request->session()->get('sign_in_email');
        $lang = is_string($l = $request->session()->get('language')) ? $l : null;

        return match (true) {
            is_string($phone) => app(SignInCodes::class)->send(Phone::from($phone), $lang), is_string($email) => app(EmailDoor::class)->send(Email::from($email), $lang), default => false
        };
    }

    /** False: nobody has said who it is. Null: the code is wrong. */
    private function byCode(Request $request, string $code): Account|false|null
    {
        $phone = $request->session()->get('sign_in_phone');
        $email = $request->session()->get('sign_in_email');

        return match (true) {
            is_string($phone) => app(SignInCodes::class)->check(Phone::from($phone), $code) ? Account::forPhone(Phone::from($phone)) : null, is_string($email) => app(EmailDoor::class)->enter(Email::from($email), $code), default => false
        };
    }

    private function who(Request $request): ?string
    {
        $who = $request->session()->get('sign_in_phone') ?? $request->session()->get('sign_in_email');

        return is_string($who) ? $who : null;
    }

    /** Without making one: a wrong password must not leave an account behind. */
    private function known(Request $request): ?Account
    {
        $phone = $request->session()->get('sign_in_phone');
        $email = $request->session()->get('sign_in_email');

        return is_string($phone) ? Account::query()->where('phone_index', Phone::from($phone)->index())->first() : (is_string($email) ? app(EmailDoor::class)->account(Email::from($email)) : null);
    }

    /** @param  list<Proof>  $proofs */
    private function wait(Request $request, Account $account, array $proofs, string $needs): RedirectResponse
    {
        $request->session()->put('sign_in_waits', ['id' => $account->id, 'proofs' => array_map(fn (Proof $p): string => $p->value, $proofs), 'needs' => $needs, 'until' => now()->addMinutes(SignInCodes::MINUTES)->getTimestamp()]);

        return to_route('sign-in');
    }

    /** @return ?array{account: Account, proofs: list<Proof>, needs: string} */
    private function waits(Request $request): ?array
    {
        $waits = $request->session()->get('sign_in_waits');

        if (! is_array($waits) || ($waits['until'] ?? 0) <= now()->getTimestamp()) {
            return null;
        }

        $account = Account::query()->whereKey($waits['id'])->first();

        return $account === null ? null : ['account' => $account, 'proofs' => array_values(array_map(Proof::from(...), $waits['proofs'])), 'needs' => (string) $waits['needs']];
    }
}
