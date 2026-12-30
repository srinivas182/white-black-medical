<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Identity\Account;
use App\Refusal;
use App\Words\Languages;
use App\Words\WordTrials;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/** The language of the pages for patients. The texts hold nothing about a person, so everybody may read them. */
final class LanguageController extends Controller
{
    public function texts(Request $request, string $lang, Languages $languages): Response
    {
        $languages->mayChoose($lang) || abort(404);
        $version = $languages->version($lang);
        $response = new JsonResponse(['lang' => $lang, 'version' => $version, 'texts' => (object) $languages->texts($lang)]);
        $response->setEtag($version);
        // With its version in the address it never changes. Without it, the phone asks again.
        $response->headers->set('Cache-Control', $request->query('v') === $version ? 'public, max-age=604800, immutable' : 'public, no-cache');
        $response->isNotModified($request);

        return $response;
    }

    public function list(Languages $languages): JsonResponse
    {
        return response()->json(['choices' => $languages->choices(), 'test' => Languages::isTest()]);
    }

    public function choose(Request $request, Languages $languages): RedirectResponse
    {
        $this->keep($request, $languages);

        return back();
    }

    public function chooseInApp(Request $request, Languages $languages): JsonResponse
    {
        return response()->json(['language' => $this->keep($request, $languages)]);
    }

    /** A patient did not understand one of our texts. Kept without the person. */
    public function unclear(Request $request, Languages $languages, WordTrials $trials): RedirectResponse
    {
        abort_unless($trials->on(), 404);
        $said = $request->validate(['text' => ['required', 'string', 'max:2000'], 'why' => ['required', Rule::in(WordTrials::WHYS)]], ['text.*' => 'Choose the text.', 'why.*' => 'Tell us why.']);
        $trials->doubt($languages->now($request), $said['text'], $said['why']);

        return back()->with('message', ['kind' => 'done', 'title' => 'Thank you', 'text' => 'We look at this text. We do not know who told us.']);
    }

    private function keep(Request $request, Languages $languages): string
    {
        $lang = $request->validate(['language' => ['required', 'string', 'max:3']], ['language.*' => 'Choose a language.'])['language'];
        $lang === 'en' || $languages->mayChoose($lang) || throw new Refusal('This language is not ready yet.');
        $request->hasSession() && $request->session()->put('language', $lang);
        $account = $request->user();
        $account instanceof Account && $account->forceFill(['language' => $lang === 'en' ? null : $lang])->save();

        return $lang;
    }
}
