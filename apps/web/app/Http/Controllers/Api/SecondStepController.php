<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Identity\Account;
use App\Identity\AppToken;
use App\Identity\Passwords;
use App\Identity\SecondStep;
use App\Refusal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class SecondStepController extends Controller
{
    public function show(Request $request, SecondStep $step, Passwords $passwords): JsonResponse
    {
        $account = $this->account($request);

        if ($step->isReady($account)) {
            return response()->json(['setup' => null]);
        }

        // On the same phone nobody can scan a picture, so the app opens the authenticator with this address.
        $setup = $step->prepare($account);

        return response()->json(['setup' => ['secret' => $setup['secret'], 'address' => $setup['address']], 'needsPassword' => $this->needsPassword($account, $passwords)]);
    }

    public function setUp(Request $request, SecondStep $step, Passwords $passwords): JsonResponse
    {
        $account = $this->account($request);

        if ($this->needsPassword($account, $passwords)) {
            $typed = $request->validate(['password' => ['required', 'string', 'max:200']], ['password.*' => 'Type your password too.'])['password'];
            $passwords->fits($account, $typed, $account->phone) || throw new Refusal('This password is wrong. Capital letters count.');
        }

        $codes = $step->confirm($account, $this->code($request));
        $this->token($request)->passedSecondStep();

        return response()->json(['recoveryCodes' => $codes]);
    }

    public function check(Request $request, SecondStep $step): JsonResponse
    {
        if (! $step->check($this->account($request), $this->code($request))) {
            throw new Refusal('The code is not right. Wait for the next one in the app and type it again.');
        }

        $this->token($request)->passedSecondStep();

        return response()->json(['ok' => true]);
    }

    /** Whoever holds only the phone number of somebody must not connect an app of their own. */
    private function needsPassword(Account $account, Passwords $passwords): bool
    {
        return $passwords->has($account) && ! $passwords->isReleased($account);
    }

    private function token(Request $request): AppToken
    {
        return $this->account($request)->currentAccessToken();
    }

    private function code(Request $request): string
    {
        return $request->validate(['code' => ['required', 'string', 'max:20']], ['code.*' => 'Type the code from your authenticator app.'])['code'];
    }
}
