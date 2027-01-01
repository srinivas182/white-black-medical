<?php

declare(strict_types=1);

namespace App\Http\Controllers\Identity;

use App\Http\Controllers\Controller;
use App\Identity\Account;
use App\Identity\EmailDoor;
use App\Identity\OwnDevices;
use App\Identity\Passkeys;
use App\Identity\Passwords;
use App\Identity\Proof;
use App\Identity\Proofs;
use App\Identity\SecondStep;
use App\Messages\Messenger;
use App\Privacy\SignedIn;
use App\Refusal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** My sign-in: password, fingerprint and face, authenticator app, email, and devices of my own. */
final class MySignInController extends Controller
{
    public function show(Request $request, Passwords $passwords, Passkeys $keys, OwnDevices $devices, SecondStep $step, EmailDoor $door): Response
    {
        $account = $this->account($request);

        return Inertia::render('MySignIn', [
            'password' => $passwords->has($account), 'least' => Passwords::LEAST, 'keys' => $keys->list($account), 'devices' => $devices->list($request, $account),
            'app' => $step->isReady($account), 'email' => $door->of($account)?->masked(), 'works' => OwnDevices::works($account), 'sure' => Proofs::fresh($request),
        ]);
    }

    /** Somebody else may sit at this screen now. So changes of the sign-in need a proof of the last ten minutes. */
    public function sure(Request $request, Passwords $passwords): RedirectResponse
    {
        $typed = $request->validate(['password' => ['required', 'string', 'max:200']], ['password.*' => 'Type your password.'])['password'];
        $account = $this->account($request);
        $passwords->fits($account, $typed, $account->phone) || throw new Refusal('This password is wrong. Capital letters count.');
        Proofs::add($request, Proof::Password);

        return to_route('my-sign-in');
    }

    public function password(Request $request, Passwords $passwords, SignedIn $signedIn, Passkeys $keys): RedirectResponse
    {
        $data = $request->validate(['password' => ['required', 'string', 'max:200']], ['password.*' => 'Type a new password.']);
        $account = $this->sureOf($request);

        // With a code alone somebody who works cannot change a password: the phone number could be in other hands.
        if ($passwords->has($account) && OwnDevices::works($account) && ! Proofs::enoughForWork($request) && ! $passwords->isReleased($account)) {
            throw new Refusal('Show a second proof first: open a place where you work. Or ask the owner of your centre to let you choose a new password.');
        }

        $passwords->choose($account, $data['password']);
        $signedIn->endAllOthers($account, null, $request);
        app(OwnDevices::class)->forget($account);
        $this->tell($account, 'A new password was chosen');

        return to_route('my-sign-in')->with('message', $this->saved('Your new password works', 'Everybody else who was signed in with this account is out now.'));
    }

    public function keyOptions(Request $request, Passkeys $keys): JsonResponse
    {
        return JsonResponse::fromJsonString($keys->offer($request, $this->sureOf($request)));
    }

    public function addKey(Request $request, Passkeys $keys): RedirectResponse
    {
        $answer = $request->validate(['answer' => ['required', 'string', 'max:20000']])['answer'];
        $account = $this->sureOf($request);
        OwnDevices::works($account) && ! Proofs::enoughForWork($request) && throw new Refusal('Open a place where you work first. Then add your fingerprint or face.');
        $keys->add($request, $account, $answer);
        $this->tell($account, 'Fingerprint or face was added');

        return to_route('my-sign-in')->with('message', $this->saved('Fingerprint or face is ready', 'Next time tap "Fingerprint or face" on the sign-in page.'));
    }

    public function removeKey(Request $request, string $key, Passkeys $keys): RedirectResponse
    {
        $keys->remove($this->sureOf($request), $key);

        return to_route('my-sign-in')->with('message', $this->saved('It is taken out', 'This device needs the password again.'));
    }

    public function forgetDevice(Request $request, string $device, OwnDevices $devices): RedirectResponse
    {
        $devices->forget($this->account($request), $device);

        return to_route('my-sign-in')->with('message', $this->saved('The device is forgotten', 'It needs a code again the next time.'));
    }

    private function sureOf(Request $request): Account
    {
        return Proofs::fresh($request) ? $this->account($request) : throw new Refusal('Type your password first. It was some time ago.');
    }

    private function tell(Account $account, string $what): void
    {
        app(Messenger::class)->fromHq('sign_in_changed', ['name' => $what, 'link' => route('sign-in')], $account->phone, 'account');
    }

    /** @return array{kind: string, title: string, text: string} */
    private function saved(string $title, string $text): array
    {
        return ['kind' => 'done', 'title' => $title, 'text' => $text];
    }
}
