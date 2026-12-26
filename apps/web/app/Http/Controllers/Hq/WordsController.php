<?php

declare(strict_types=1);

namespace App\Http\Controllers\Hq;

use App\Access\HqAbility;
use App\Files\Table;
use App\Refusal;
use App\Words\WordDesk;
use App\Words\WordReport;
use App\Words\WordRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as Download;
use Illuminate\Http\UploadedFile;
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
