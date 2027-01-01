<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Identity\Account;
use App\Identity\AppToken;
use App\Identity\Phone;
use App\Identity\SignInCodes;
use App\Identity\TestCode;
use App\Privacy\AccountEvents;
use App\Refusal;
use App\Words\Languages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

final class SignInController extends Controller
{
    public function send(Request $request, SignInCodes $codes): JsonResponse
    {
        $phone = $this->phone($request);

        return response()->json(['sentTo' => $phone->masked(), 'minutes' => SignInCodes::MINUTES, 'testCode' => $codes->send($phone, $this->language($request)), 'needsPassword' => app(TestCode::class)->wantsPassword($phone)]);
    }

    public function check(Request $request, SignInCodes $codes, AccountEvents $events): JsonResponse
    {
        $phone = $this->phone($request);
        $data = $request->validate(['code' => ['required', 'digits:6'], 'device' => ['required', 'string', 'max:80'], 'password' => ['nullable', 'string', 'max:200']], ['code.*' => 'Type the 6 numbers from the message.']);

        if (app(TestCode::class)->wantsPassword($phone) && ! app(TestCode::class)->passwordFits($data['password'] ?? '')) {
            throw ValidationException::withMessages(['password' => 'Type the password of the test system.']);
        }

        if (! $codes->check($phone, $data['code'])) {
            throw new Refusal('This code is wrong or too old. Check the numbers, or ask for a new code.');
        }

        $account = Account::forPhone($phone);
        $account->verified_at ?? $account->update(['verified_at' => now()]);

        $lang = $this->language($request);
        $lang === null || $account->forceFill(['language' => $lang === 'en' ? null : $lang])->save();
        $events->add($account, 'sign_in', ['where' => $data['device']]);

        return response()->json(['token' => $account->createToken($data['device'], ['app'], now()->addDays(AppToken::DAYS))->plainTextToken, 'language' => app(Languages::class)->of($account)]);
    }

    public function signOut(Request $request): Response
    {
        $this->account($request)->currentAccessToken()->delete();

        return response()->noContent();
    }

    /** Chosen in the app before the sign-in. Older apps say nothing. */
    private function language(Request $request): ?string
    {
        $lang = $request->input('language');

        return is_string($lang) && ($lang === 'en' || app(Languages::class)->mayChoose($lang)) ? $lang : null;
    }

    private function phone(Request $request): Phone
    {
        $typed = $request->validate(['phone' => ['required', 'string', 'max:30']], ['phone.*' => 'Type your phone number.'])['phone'];

        try {
            return Phone::from($typed, config()->string('platform.country'));
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages(['phone' => 'Check the number. '.Phone::hint()]);
        }
    }
}
