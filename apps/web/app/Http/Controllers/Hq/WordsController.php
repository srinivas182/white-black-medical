<?php

declare(strict_types=1);

namespace App\Http\Controllers\Hq;

use App\Access\HqAbility;
use App\Files\Table;
use App\Refusal;
use App\Words\AddedLanguages;
use App\Words\WordDesk;
use App\Words\WordReport;
use App\Words\WordRules;
use App\Words\WordTrials;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as Download;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Our texts for patients in other languages. A native speaker reads each of them before a patient does. */
final class WordsController extends HqController
{
    public function index(Request $request, WordReport $report, WordRules $rules, ?string $lang = null): Response
    {
        $this->allow($request, HqAbility::CheckWords);
        $pick = fn (string $name, array $known): string => in_array($value = $request->string($name)->toString(), $known, true) ? $value : '';

        return Inertia::render('hq/Words', [...$this->frame($request), 'board' => $report->page($lang ?? (string) array_key_first($rules->languages()), $pick('place', array_keys($rules->places())), $pick('state', ['missing', 'draft', 'half', 'checked']), trim($request->string('find')->limit(80, '')->toString()))]);
    }

    public function write(Request $request, string $lang, string $word, WordDesk $desk): RedirectResponse
    {
        $this->allow($request, HqAbility::CheckWords);
        $said = $request->validate(['text' => ['required', 'string', 'max:2000'], 'version' => ['required', 'integer', 'min:0']], ['text.*' => 'Write the text first.']);
        $desk->write($lang, $word, $said['text'], (int) $said['version'], $this->me($request)->name);

        return back()->with('message', $this->done('Saved as a draft', 'A native speaker has to read it before a patient sees it.'));
    }

    public function check(Request $request, string $lang, string $word, WordDesk $desk): RedirectResponse
    {
        $this->allow($request, HqAbility::CheckWords);
        $said = $request->validate(['name' => ['required', 'string', 'max:80'], 'read' => ['accepted'], 'version' => ['required', 'integer', 'min:0']], ['name.*' => 'Type the first and last name of the person who read it.', 'read.*' => 'Tick the box when this person has read it.']);
        $row = $desk->check($lang, $word, $said['name'], (int) $said['version'], $this->me($request)->name);

        return back()->with('message', $row->state === 'half' ? $this->done('One of two', 'It is about health or privacy, so a second person has to read it too.') : $this->done('Checked', 'Patients who chose this language see it now.'));
    }

    public function back(Request $request, string $lang, string $word, WordDesk $desk): RedirectResponse
    {
        $this->allow($request, HqAbility::CheckWords);
        $desk->back($lang, $word, (int) $request->validate(['version' => ['required', 'integer', 'min:0']])['version'], $this->me($request)->name);

        return back()->with('message', $this->done('Taken back', 'Patients read it in English until it is checked again.'));
    }

    public function language(Request $request, AddedLanguages $added): RedirectResponse
    {
        $this->allow($request, HqAbility::CheckWords);
        $request->merge(['key' => mb_strtolower($request->string('key')->trim()->toString())]);
        $said = $request->validate(['key' => ['required', 'regex:/^[a-z]{2,3}$/'], 'title' => ['required', 'string', 'min:2', 'max:60']], ['key.*' => 'Two or three letters, as in the official list of languages. For Kiswahili it is sw.', 'title.*' => 'Write the name in the language itself.']);
        $added->add($said['key'], str($said['title'])->squish()->toString(), $this->me($request));

        return to_route('hq.words', $said['key'])->with('message', $this->done('The language is there', 'All texts are empty. Take the table for a translator.'));
    }

    public function languageOff(Request $request, string $lang, AddedLanguages $added): RedirectResponse
    {
        $this->allow($request, HqAbility::CheckWords);
        $added->drop($lang, $this->me($request));

        return to_route('hq.words')->with('message', $this->done('Taken out', 'Nobody had written a text in it.'));
    }

    public function trials(Request $request, string $lang, WordTrials $trials, WordRules $rules): Response
    {
        $this->allow($request, HqAbility::CheckWords);
        $place = $request->string('place')->toString();

        return Inertia::render('hq/WordTrials', [...$this->frame($request), 'board' => $trials->page($lang, isset($rules->places()[$place]) ? $place : '')]);
    }

    public function try(Request $request, string $lang, string $word, WordTrials $trials): RedirectResponse
    {
        $this->allow($request, HqAbility::CheckWords);
        $said = $request->validate(['mark' => ['required', 'string', 'size:16'], 'person' => ['required', 'uuid'], 'result' => ['required', Rule::in(WordTrials::RESULTS)], 'said' => ['nullable', 'string', 'max:300']], ['result.*' => 'Say if the person understood it.', 'said.*' => 'At most 300 letters.']);
        /** @var 'yes'|'partly'|'no' $result */
        $result = $said['result'];
        $trials->try($lang, $word, $said['mark'], $said['person'], $result, str($said['said'] ?? '')->squish()->toString() ?: null, $this->me($request)->name);

        return back();
    }

    public function table(Request $request, string $lang, WordDesk $desk): Download
    {
        $this->allow($request, HqAbility::CheckWords);

        return Table::download($desk->export($lang), "texts-{$lang}");
    }

    public function import(Request $request, string $lang, WordDesk $desk): RedirectResponse
    {
        $this->allow($request, HqAbility::CheckWords);
        $request->validate(['file' => ['required', 'file', 'max:2048']], ['file.*' => 'Choose the table, up to 2 MB.']);
        $file = $request->file('file');
        $done = $desk->import($lang, $file instanceof UploadedFile ? $file->getContent() : throw new Refusal('Choose the table.'), $this->me($request)->name);
        $count = count($done['wrong']);

        return back()->with('message', $count > 0
            ? ['kind' => 'stopped', 'title' => "{$done['saved']} saved, {$count} not", 'text' => implode(' ', array_slice($done['wrong'], 0, 3)).($count > 3 ? ' And others.' : '')]
            : $this->done("{$done['saved']} saved as drafts", 'Each of them has to be read before a patient sees it.'));
    }
}
