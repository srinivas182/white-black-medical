<?php

declare(strict_types=1);

namespace App\Http\Controllers\Identity;

use App\Http\Controllers\Controller;
use App\Http\Middleware\RequireSecondStep;
use App\Identity\SecondStep;
use App\Identity\TestCode;
use App\Refusal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;

final class SecondStepController extends Controller
{
    public function show(Request $request, SecondStep $step): Response
    {
        $account = $this->account($request);

        return Inertia::render('SecondStep', [
            'setup' => $step->isReady($account) ? null : Arr::only($step->prepare($account), ['secret', 'picture']),
            'team' => app(TestCode::class)->isOn(),
            'recoveryCodes' => $request->session()->get('recovery_codes'),
        ]);
    }

    public function confirm(Request $request, SecondStep $step): RedirectResponse
    {
        $plain = $step->confirm($this->account($request), $this->code($request));
        RequireSecondStep::passed($request);

        return to_route('second-step')->with('recovery_codes', $plain);
    }

    public function check(Request $request, SecondStep $step): RedirectResponse
    {
        if (! $step->check($this->account($request), $this->code($request))) {
            throw new Refusal('The code is not right. Wait for the next one in the app and type it again.');
        }

        RequireSecondStep::passed($request);

        return redirect()->intended('/start');
    }

    private function code(Request $request): string
    {
        return $request->validate(['code' => ['required', 'string', 'max:20']], ['code.*' => 'Type the code from your authenticator app.'])['code'];
    }
}
