<?php

declare(strict_types=1);

namespace App\Http\Controllers\Identity;

use App\Http\Controllers\Controller;
use App\Identity\Email;
use App\Identity\EmailDoor;
use App\Identity\TestCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** An email address as a second way to sign in. */
final class EmailController extends Controller
{
    public function show(Request $request, EmailDoor $door): Response
    {
        $wanted = $request->session()->get('new_email');

        return Inertia::render('MyEmail', ['now' => $door->of($this->account($request))?->masked(), 'sentTo' => is_string($wanted) ? Email::from($wanted)->masked() : null, 'on' => $door->isOn(), 'team' => app(TestCode::class)->isOn(), 'testCode' => $request->session()->get('test_code')]);
    }

    public function ask(Request $request, EmailDoor $door): RedirectResponse
    {
        try {
            $email = Email::from($request->validate(['email' => ['required', 'string', 'max:190']], ['email.*' => 'Type your email address.'])['email']);
        } catch (InvalidArgumentException) {
            return back()->withErrors(['email' => 'Check the email address, for example name@example.com.']);
        }

        $code = $door->ask($this->account($request), $email);
        $request->session()->put('new_email', (string) $email);

        return to_route('email')->with('test_code', $code);
    }

    public function confirm(Request $request, EmailDoor $door): RedirectResponse
    {
        $code = $request->validate(['code' => ['required', 'digits:6']], ['code.*' => 'Type the 6 numbers from the email.'])['code'];
        $wanted = $request->session()->get('new_email');

        if (is_string($wanted)) {
            $door->confirm($this->account($request), Email::from($wanted), $code);
            $request->session()->forget('new_email');
        }

        return to_route('email')->with('message', ['kind' => 'done', 'title' => 'Your email is saved', 'text' => 'Next time you can sign in with it or with your phone.']);
    }

    public function other(Request $request): RedirectResponse
    {
        $request->session()->forget('new_email');

        return to_route('email');
    }

    public function remove(Request $request, EmailDoor $door): RedirectResponse
    {
        $door->remove($this->account($request));

        return to_route('email')->with('message', ['kind' => 'done', 'title' => 'The email is taken out', 'text' => 'You sign in with your phone number.']);
    }
}
