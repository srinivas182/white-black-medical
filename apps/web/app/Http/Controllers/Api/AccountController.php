<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Country\Country;
use App\Http\Controllers\Controller;
use App\Identity\Account;
use App\Identity\AppToken;
use App\Identity\FrontDoor;
use App\Privacy\Leaving;
use App\Push\PushDesk;
use App\Push\PushRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** My account in a phone app: notifications on this phone, and deleting the account. The same for patients and staff. */
final class AccountController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return $this->state($request, $request->string('app')->toString() === 'care' ? 'care' : 'patient');
    }

    public function keepPhone(Request $request): JsonResponse
    {
        $said = $request->validate([
            'app' => ['required', Rule::in(['patient', 'care'])], 'address' => ['nullable', 'string', 'max:120', 'regex:/^Expo(nent)?PushToken\[[A-Za-z0-9_-]{8,90}\]$/'],
            'off' => ['array', 'max:20'], 'off.*' => ['string', 'max:20'], 'quiet' => ['required', 'boolean'],
        ], ['address.*' => 'This phone gave no address for notifications. Try again.']);
        app(PushDesk::class)->keep($this->account($request), $this->token($request), $said['app'], $said['address'] ?? null, array_values($said['off'] ?? []), (bool) $said['quiet']);

        return $this->state($request, $said['app']);
    }

    public function dropPhone(Request $request): JsonResponse
    {
        $phone = app(PushDesk::class)->here($this->token($request));
        $phone?->delete();

        return $this->state($request, $phone->app ?? $request->string('app')->toString());
    }

    public function sample(Request $request): JsonResponse
    {
        app(PushDesk::class)->sample(app(PushDesk::class)->here($this->token($request)) ?? abort(404));

        return response()->json(['sent' => true]);
    }

    public function open(Request $request): JsonResponse
    {
        return response()->json(['open' => app(PushDesk::class)->open($this->account($request), $this->named($request, 'note'))]);
    }

    public function leave(Request $request): JsonResponse
    {
        $account = $this->account($request);
        $said = $request->validate(['born' => [Rule::requiredIf(app(FrontDoor::class)->hasLock($account)), 'nullable', 'date_format:Y-m-d'], 'sure' => ['accepted']], ['born.*' => 'Type your birth date.', 'sure.*' => 'Read what happens, then tick the box.']);
        app(Leaving::class)->ask($account, $said['born'] ?? '');

        return response()->json(['days' => Leaving::DAYS]);
    }

    public function stay(Request $request): JsonResponse
    {
        app(Leaving::class)->keep($this->account($request));

        return $this->state($request, $request->string('app')->toString());
    }

    private function state(Request $request, string $app): JsonResponse
    {
        $account = Account::query()->findOrFail($this->account($request)->id);
        $phone = app(PushDesk::class)->here($this->token($request));

        return response()->json([
            'notices' => ['ready' => app(PushDesk::class)->connection() !== null, 'on' => $phone !== null, 'off' => $phone->off ?? [], 'quiet' => $phone->quiet ?? true, 'groups' => app(PushRules::class)->of($app === 'care' ? 'care' : 'patient')],
            'leave' => ['on' => $account->leave_on?->copy()->setTimezone(Country::zone())->format('j F Y'), 'why' => app(Leaving::class)->blocked($account), 'born' => app(FrontDoor::class)->hasLock($account), 'days' => Leaving::DAYS],
            'pages' => ['privacy' => route('privacy'), 'support' => route('support')],
        ])->header('Cache-Control', 'no-store, private');
    }

    private function token(Request $request): AppToken
    {
        return $this->account($request)->currentAccessToken();
    }
}
