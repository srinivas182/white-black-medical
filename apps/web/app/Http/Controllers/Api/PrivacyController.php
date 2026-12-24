<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ConsentRequest;
use App\Identity\Account;
use App\Privacy\AccountEvents;
use App\Privacy\ConsentBook;
use App\Privacy\SignedIn;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Every step answers with the whole new state, so the app never shows something old. */
final class PrivacyController extends Controller
{
    public function __construct(private readonly ConsentBook $consents, private readonly SignedIn $signedIn, private readonly AccountEvents $events) {}

    public function index(Request $request): JsonResponse
    {
        return $this->state($this->account($request));
    }

    public function answer(ConsentRequest $request): JsonResponse
    {
        $this->consents->answer($this->account($request), $request->person(), $request->purpose(), $request->yes(), $request->asked(), 'app');

        return $this->state($this->account($request));
    }

    public function endPhone(Request $request, int $phone): JsonResponse
    {
        $this->signedIn->endPhone($this->account($request), $phone);

        return $this->state($this->account($request));
    }

    public function endAll(Request $request): JsonResponse
    {
        $account = $this->account($request);
        $this->signedIn->endAllOthers($account, $account->currentAccessToken(), null);

        return $this->state($account);
    }

    private function state(Account $account): JsonResponse
    {
        return response()->json([
            'questions' => $this->consents->purposes(),
            'people' => $this->consents->overview($account),
            'phones' => $this->signedIn->phones($account, $account->currentAccessToken()),
            'history' => $this->events->latest($account, 30),
        ]);
    }
}
