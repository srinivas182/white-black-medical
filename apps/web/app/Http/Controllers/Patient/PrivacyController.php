<?php

declare(strict_types=1);

namespace App\Http\Controllers\Patient;

use App\Http\Controllers\Controller;
use App\Http\Requests\ConsentRequest;
use App\Privacy\AccountEvents;
use App\Privacy\ConsentBook;
use App\Privacy\MyData;
use App\Privacy\SignedIn;
use App\Refusal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as FileResponse;

final class PrivacyController extends Controller
{
    /** A computer that was left open must not give away a whole family. */
    private const int FRESH_SECONDS = 900;

    public function index(Request $request, ConsentBook $consents, SignedIn $signedIn, AccountEvents $events): Response
    {
        $account = $this->account($request);

        return Inertia::render('MyPrivacy', [
            'questions' => $consents->purposes(),
            'people' => $consents->overview($account),
            'phones' => $signedIn->phones($account, null),
            'history' => $events->latest($account, 30),
        ]);
    }

    public function answer(ConsentRequest $request, ConsentBook $consents): RedirectResponse
    {
        $person = $consents->answer($this->account($request), $request->person(), $request->purpose(), $request->yes(), $request->asked(), 'website');

        return back()->with('message', $this->done("Saved for {$person->first_name}", 'You can change your mind at any time.'));
    }

    public function endPhone(Request $request, int $phone, SignedIn $signedIn): RedirectResponse
    {
        $signedIn->endPhone($this->account($request), $phone);

        return back()->with('message', $this->done('The phone is signed out', 'It needs a new code to sign in again.'));
    }

    public function endAll(Request $request, SignedIn $signedIn): RedirectResponse
    {
        $signedIn->endAllOthers($this->account($request), null, $request);

        return back()->with('message', $this->done('You are signed out everywhere else', 'Only this browser is still signed in.'));
    }

    public function download(Request $request, string $kind, MyData $data): FileResponse
    {
        $signedIn = $request->session()->get('signed_in_at');

        if (! is_int($signedIn) || now()->getTimestamp() - $signedIn > self::FRESH_SECONDS) {
            throw new Refusal('To protect you, a download needs a fresh sign-in. Sign out, sign in again and come back here.');
        }

        $all = $data->collect($this->account($request));

        [$body, $type] = $kind === 'json'
            ? [json_encode($all, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), 'application/json']
            : [view('my-data', $all)->render(), 'text/html'];

        return response($body, 200, ['Content-Type' => "{$type}; charset=utf-8", 'Content-Disposition' => "attachment; filename=\"my-data.{$kind}\"", 'Cache-Control' => 'no-store']);
    }
}
