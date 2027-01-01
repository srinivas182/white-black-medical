<?php

declare(strict_types=1);

namespace App\Http\Controllers\Identity;

use App\Http\Controllers\Controller;
use App\Identity\Passkeys;
use App\Identity\Passwords;
use App\Identity\Phone;
use App\Identity\Proof;
use App\Identity\Proofs;
use App\Identity\SecondStep;
use App\Identity\SignInCodes;
use App\Identity\TestCode;
use App\Refusal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;

/** One more proof before somebody works, and again after 30 quiet minutes. Which ones are enough: see App\Identity\Proofs. */
final class SecondStepController extends Controller
{
    public function show(Request $request, SecondStep $step): Response
    {
        $ways = $this->ways($request);
        $account = $this->account($request);
        $way = in_array($wish = $request->query('way'), $ways, true) ? $wish : ($ways[0] ?? 'none');

        return Inertia::render('SecondStep', [
            'way' => $way, 'ways' => $ways, 'strong' => $request->session()->get('need_strong') === true,
            'setup' => $way === 'setup' ? Arr::only($step->prepare($account), ['secret', 'picture']) : null,
            'recoveryCodes' => $request->session()->get('recovery_codes'), 'testCode' => $request->session()->get('test_code'),
            'sentTo' => $request->session()->get('second_code_sent') === true ? Phone::from($account->phone)->masked() : null,
        ]);
    }

    /** An authenticator app for the first time. */
    public function confirm(Request $request, SecondStep $step): RedirectResponse
    {
        in_array('setup', $this->ways($request), true) || throw new Refusal('Show first who you are, in one of the other ways.');
        $plain = $step->confirm($this->account($request), $this->typed($request));
        Proofs::add($request, Proof::App);
        $request->session()->get('strong') === true && $request->session()->forget('need_strong');

        return to_route('second-step')->with('recovery_codes', $plain);
    }

    public function check(Request $request, SecondStep $step): RedirectResponse
    {
        if (! $step->check($this->account($request), $this->typed($request))) {
            throw new Refusal('The code is not right. Wait for the next one in the app and type it again.');
        }

        return $this->on($request, Proof::App);
    }

    public function password(Request $request, Passwords $passwords): RedirectResponse
    {
        $typed = $request->validate(['password' => ['required', 'string', 'max:200']], ['password.*' => 'Type your password.'])['password'];
        $account = $this->account($request);
        $passwords->fits($account, $typed, $account->phone) || throw new Refusal('This password is wrong. Capital letters count.');

        return $this->on($request, Proof::Password);
    }

    /** Somebody who works, and has no password yet. */
    public function choose(Request $request, Passwords $passwords): RedirectResponse
    {
        $new = $request->validate(['password' => ['required', 'string', 'max:200']], ['password.*' => 'Type a new password.'])['password'];
        in_array('choose', $this->ways($request), true) || throw new Refusal('You have a password already. Change it under My sign-in.');
        $passwords->choose($this->account($request), $new);

        return $this->on($request, Proof::Password);
    }

    public function sendCode(Request $request, SignInCodes $codes): RedirectResponse
    {
        in_array('code', $this->ways($request), true) || throw new Refusal('Choose another way.');
        $account = $this->account($request);

        return to_route('second-step', ['way' => 'code'])->with('test_code', $codes->send(Phone::from($account->phone), $account->language))->with('second_code_sent', true);
    }

    public function code(Request $request, SignInCodes $codes): RedirectResponse
    {
        $typed = $request->validate(['code' => ['required', 'digits:6']], ['code.*' => 'Type the 6 numbers from the message.'])['code'];
        in_array('code', $this->ways($request), true) && $codes->check(Phone::from($this->account($request)->phone), $typed) || throw new Refusal('This code is wrong or too old. Check the numbers, or ask for a new code.');

        return $this->on($request, Proof::Code);
    }

    public function key(Request $request, Passkeys $keys): RedirectResponse
    {
        $found = $keys->enter($request, $request->validate(['answer' => ['required', 'string', 'max:20000']])['answer']);
        $found->is($this->account($request)) || throw new Refusal('This fingerprint or face belongs to another account.');

        return $this->on($request, Proof::Key);
    }

    private function on(Request $request, Proof $proof): RedirectResponse
    {
        Proofs::add($request, $proof);

        if (! Proofs::enoughForWork($request) || ($request->session()->get('need_strong') === true && $request->session()->get('strong') !== true)) {
            return to_route('second-step');
        }

        $request->session()->forget('need_strong');

        return redirect()->intended('/start');
    }

    /**
     * What this person can do now, the best one first.
     *
     * @return list<string> test, key, app, password, code, choose or setup
     */
    private function ways(Request $request): array
    {
        $account = $this->account($request);

        if (app(TestCode::class)->isForApp($account)) {
            return ['test'];
        }

        $passwords = app(Passwords::class);
        $strong = $request->session()->get('need_strong') === true;
        // After a quiet time each proof counts again. Before that it has to be another one than those shown already.
        $again = Proofs::enoughForWork($request);
        $open = fn (Proof $p): bool => ! $strong && ($again || ! Proofs::has($request, $p));
        $app = app(SecondStep::class)->isReady($account);
        $own = $passwords->has($account);
        // Whoever holds only the phone number of somebody must not choose a password or an app for that person.
        $first = ! $own && ! $app || ($passwords->isReleased($account) && ! $app);

        return array_values(array_filter([
            app(Passkeys::class)->has($account) ? 'key' : null,
            $app ? 'app' : null,
            // Without an app yet, the password comes first and then the app.
            $own && ($open(Proof::Password) || ($strong && ! $app && ! Proofs::has($request, Proof::Password))) ? 'password' : null,
            $open(Proof::Code) ? 'code' : null,
            $first && ! $strong && ! Proofs::has($request, Proof::Password) ? 'choose' : null,
            ! $app && ($first || Proofs::has($request, Proof::Password)) ? 'setup' : null,
        ]));
    }

    private function typed(Request $request): string
    {
        return $request->validate(['code' => ['required', 'string', 'max:20']], ['code.*' => 'Type the code from your authenticator app.'])['code'];
    }
}
