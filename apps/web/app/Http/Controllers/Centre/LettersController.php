<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Lab\LabTest;
use App\Lab\LabWork;
use App\Plain\PlainDesk;
use App\Plain\PlainPhrase;
use App\Plain\PlainReport;
use App\Plain\PlainRules;
use App\Plain\PlainTest;
use App\Plain\ResultLetter;
use App\TestWords\TestWordDesk;
use App\Updates\Updates;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as Sound;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Results in plain words, on the side of the doctor: show one, answer questions, and the words about each test. */
final class LettersController extends CentreController
{
    public function index(Request $request, PlainReport $report): Response
    {
        $this->doctor($request);

        return Inertia::render('centre/Letters', [...$this->frame($request), 'page' => $report->page($this->centre($request), $this->me($request))]);
    }

    public function show(Request $request, PlainDesk $desk, PlainRules $rules): RedirectResponse
    {
        $this->doctor($request);
        $said = $request->validate([
            'seen' => ['required', 'integer'], 'head' => ['required', Rule::in(array_keys($rules->heads))], 'next' => ['required', Rule::in(array_keys($rules->nexts))], 'next_on' => ['nullable', 'date_format:Y-m-d'], 'lang' => ['required', Rule::in(array_keys($rules->langs))],
            'advice' => ['required', 'string', 'min:3', 'max:600'], 'told' => ['boolean'], 'tell' => ['boolean'], 'seconds' => ['nullable', 'integer', 'between:1,'.($rules->voiceSeconds + 5)],
            // Browsers call a sound without a picture a video too. The desk looks at the first bytes.
            'voice' => ['nullable', 'file', "max:{$rules->voiceKilobytes}"],
        ], ['head.*' => 'Choose how it looks.', 'next.*' => 'Choose what comes next.', 'next_on.*' => 'Choose a day.', 'lang.*' => 'Choose a language.', 'advice.max' => 'Use at most 600 letters.', 'advice.*' => 'Write in simple words what it means and what to do.', 'voice.*' => 'This is too long. Speak at most 2 minutes.', 'seconds.*' => 'Speak at most 2 minutes.']);
        $file = $request->file('voice');
        $voice = $file instanceof UploadedFile ? ['sound' => (string) $file->getContent(), 'seconds' => (int) ($said['seconds'] ?? 1)] : null;
        $sent = $desk->show($this->work($request), ['head' => $said['head'], 'next' => $said['next'], 'next_on' => $said['next_on'] ?? null, 'lang' => $said['lang'], 'advice' => $this->plain($said['advice']), 'told' => $request->boolean('told'), 'tell' => $request->boolean('tell')], $voice, (int) $said['seen'], $this->centre($request), $this->me($request));

        return back()->with('message', $this->done('The patient can see it', $sent ? 'A message is on its way. It says only that something is new.' : 'In the app and on the website, with your words. No message was sent.'));
    }

    public function hide(Request $request, PlainDesk $desk): RedirectResponse
    {
        $this->doctor($request);
        $desk->hide($this->work($request), $this->me($request));

        return back()->with('message', $this->done('Taken out', 'The patient does not see it any more. It may have been read already.'));
    }

    public function answer(Request $request, PlainDesk $desk): RedirectResponse|JsonResponse
    {
        $this->doctor($request);
        $said = $request->validate(['words' => ['required', 'string', 'min:2', 'max:1000'], 'way' => ['required', Rule::in(['app', 'phone'])], 'key' => ['required', 'uuid']], ['words.*' => 'Write your answer, at most 1000 letters.']);
        $desk->answer($this->work($request), trim($said['words']), $said['way'], $said['key'], $this->centre($request), $this->me($request));

        return $this->said($request, $said['way'] === 'phone' ? $this->done('Written down', 'The patient sees it too.') : $this->done('Your answer is sent', 'The patient sees it in the app and on the website.'));
    }

    public function called(Request $request, PlainDesk $desk): RedirectResponse|JsonResponse
    {
        $this->doctor($request);
        $words = $this->plain($request->validate(['words' => ['required', 'string', 'min:3', 'max:300']], ['words.*' => 'Write what was said, at most 300 letters.'])['words']);
        $desk->called($this->work($request), $words, $this->me($request));

        return $this->said($request, $this->done('Written down', 'It is off the list.'));
    }

    public function told(Request $request, PlainDesk $desk): RedirectResponse|JsonResponse
    {
        $this->doctor($request);
        $words = $this->plain($request->validate(['words' => ['required', 'string', 'min:3', 'max:300']], ['words.*' => 'Write how the patient heard it, at most 300 letters.'])['words']);
        $desk->told($this->work($request), $words, $this->me($request));

        return $this->said($request, $this->done('Written down', 'It is off the list.'));
    }

    /** @param  array{kind: string, title: string, text: string}  $message */
    private function said(Request $request, array $message): RedirectResponse|JsonResponse
    {
        return $request->expectsJson() ? response()->json(['message' => $message]) : back()->with('message', $message);
    }

    /** What the doctor said, to listen to it again. */
    public function voice(Request $request, PlainDesk $desk): Sound
    {
        $this->doctor($request);
        $letter = ResultLetter::query()->where('work_id', $this->work($request)->id)->whereNull('gone_at')->latest()->firstOrFail();

        return self::sound($desk->voice($letter), "audio/{$letter->voice_kind}");
    }

    /* ---------- The words about each test ---------- */

    public function words(Request $request, PlainReport $report): Response
    {
        $this->writer($request);

        return Inertia::render('centre/LetterWords', [...$this->frame($request), 'page' => $report->words($this->centre($request), $this->me($request))]);
    }

    public function describe(Request $request, PlainDesk $desk): RedirectResponse
    {
        $this->writer($request);
        $said = $request->validate(['about' => ['required', 'string', 'min:5', 'max:400'], 'values' => ['array', 'max:40'], 'values.*' => ['nullable', 'string', 'max:300']], ['about.*' => 'Write in simple words what this test looks at, at most 400 letters.', 'values.*' => 'Use at most 300 letters.']);
        $row = $desk->describe(LabTest::query()->findOrFail($this->named($request, 'test')), $this->plain($said['about']), array_map(fn (?string $w): string => $this->plain((string) $w), $said['values'] ?? []), $this->me($request));

        return back()->with('message', $row->checked_at === null ? $this->done('Saved', 'Patients see it after a doctor has read it.') : $this->done('Saved', 'Patients see it from now on.'));
    }

    /** A doctor of the centre says which ready words belong to this test. */
    public function ready(Request $request, PlainDesk $desk): RedirectResponse
    {
        $this->doctor($request);
        abort_unless(app(Updates::class)->has(TestWordDesk::UPDATE, $this->centre($request)), 404);
        $said = $request->validate(['text' => ['nullable', 'string', 'max:40'], 'parts' => ['array', 'max:40'], 'parts.*' => ['nullable', 'string', 'max:40']]);
        $desk->ready(LabTest::query()->findOrFail($this->named($request, 'test')), $said['text'] ?? null, array_map(fn (?string $k): string => (string) $k, $said['parts'] ?? []), $this->me($request));

        return back()->with('message', $this->done('Saved', 'Patients see these words from now on.'));
    }

    public function check(Request $request, PlainDesk $desk): RedirectResponse
    {
        $this->doctor($request);
        $mark = $request->validate(['mark' => ['required', 'string', 'size:16']])['mark'];
        $desk->check(PlainTest::query()->where('test_id', $this->named($request, 'test'))->firstOrFail(), $mark, $this->me($request));

        return back()->with('message', $this->done('Read', 'Patients see these words from now on.'));
    }

    public function sentence(Request $request): RedirectResponse
    {
        $this->doctor($request);
        $said = $request->validate(['title' => ['required', 'string', 'min:2', 'max:60'], 'words' => ['required', 'string', 'min:3', 'max:600']], ['title.*' => 'Type a short name for it.', 'words.*' => 'Type the sentence, at most 600 letters.']);
        PlainPhrase::query()->updateOrCreate(['title' => $this->plain($said['title']), 'gone' => false], ['words' => $this->plain($said['words']), 'made_by' => $this->me($request)->id]);

        return back()->with('message', $this->done('Saved', 'It can be put under a result with one tap.'));
    }

    public function sentenceGone(Request $request): RedirectResponse
    {
        $this->doctor($request);
        PlainPhrase::query()->findOrFail($this->named($request, 'sentence'))->update(['gone' => true]);

        return back()->with('message', $this->done('Taken away', 'Results that are shown keep their words.'));
    }

    private static function sound(string $bytes, string $kind): Sound
    {
        return response($bytes, 200, ['Content-Type' => $kind, 'Content-Length' => (string) strlen($bytes), 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function plain(string $words): string
    {
        return str($words)->squish()->toString();
    }

    private function work(Request $request): LabWork
    {
        return LabWork::query()->findOrFail($this->named($request, 'work'));
    }

    private function doctor(Request $request): void
    {
        $this->allow($request, Ability::ShowResults);
        $this->allow($request, Ability::SeePatients);
        $this->here($request);
    }

    private function writer(Request $request): void
    {
        abort_unless($this->me($request)->may(Ability::ShowResults) || $this->me($request)->may(Ability::SetUpLab), 403);
        $this->here($request);
    }

    private function here(Request $request): void
    {
        abort_unless(app(PlainDesk::class)->on($this->centre($request)), 404);
    }
}
