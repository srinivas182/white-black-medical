<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Country\Country;
use App\LocalRules\LocalPages;
use App\LocalRules\PaperDesk;
use App\LocalRules\RegisterDesk;
use App\Patients\Patient;
use App\Patients\PatientBook;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The rules of the own country: numbers at the council, papers that are asked for, and what stays closed. */
final class LocalRulesController extends CentreController
{
    public function index(Request $request, LocalPages $pages): Response
    {
        $this->open($request, $this->me($request)->may(Ability::KeepRegister) ? Ability::KeepRegister : Ability::WriteLocalPapers);

        return Inertia::render('centre/LocalRules', [...$this->frame($request), 'page' => $pages->centre($this->centre($request), $this->me($request))]);
    }

    public function look(Request $request, RegisterDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::KeepRegister);
        $none = $request->input('result') === 'none';
        $today = Country::of($this->centre($request)->country)->today()->toDateString();
        $said = $request->validate(['result' => ['required', Rule::in(['yes', 'limits', 'no', 'none'])], 'number' => [$none ? 'nullable' : 'required', 'string', 'max:40'], 'how' => ['required', 'string', 'min:3', 'max:120'], 'words' => ['nullable', 'string', 'max:300'], 'on' => ['required', 'date_format:Y-m-d', "before_or_equal:{$today}", 'after:2020-01-01'], 'until' => ['nullable', 'date_format:Y-m-d']],
            ['result.*' => 'Say what stood there.', 'number.*' => 'Type the number.', 'how.*' => 'Write how you looked: page, phone or letter.', 'words.*' => 'At most 300 letters.', 'on.*' => 'Choose the day on which you looked. It cannot be in the future.', 'until.*' => 'Choose the last day, or leave it empty.']);
        /** @var 'yes'|'limits'|'no'|'none' $result */
        $result = $said['result'];
        $desk->look($this->named($request, 'member'), ['result' => $result, 'number' => trim($said['number'] ?? ''), 'how' => $this->plain($said['how']), 'words' => $this->plain($said['words'] ?? '') ?: null, 'on' => $said['on'], 'until' => $said['until'] ?? null], $this->centre($request), $this->me($request));

        return back()->with('message', $result === 'no' ? ['kind' => 'stopped', 'title' => 'Written down: may not work', 'text' => 'The program stops nobody. Decide today with this person, and call the council.'] : $this->done('Written down', 'Your name and the day stand beside it.'));
    }

    public function patient(Request $request, PatientBook $book, LocalPages $pages): Response
    {
        $this->open($request, Ability::WriteLocalPapers);

        return Inertia::render('centre/LocalPapers', [...$this->frame($request), 'page' => $pages->patient($book->open($this->named($request, 'patient'), $this->me($request)), $this->centre($request), $this->me($request))]);
    }

    public function sign(Request $request, PaperDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::WriteLocalPapers);
        $said = $request->validate(['form' => ['required', 'uuid'], 'answers' => ['present', 'array', 'max:40'], 'answers.*' => ['nullable'], 'key' => ['required', 'uuid']], ['form.*' => 'Choose the paper.']);
        /** @var array<string, mixed> $answers */
        $answers = $said['answers'];
        $paper = $desk->sign($said['form'], Patient::query()->findOrFail($this->named($request, 'patient')), $answers, $said['key'], $this->centre($request), $this->me($request));

        return to_route('centre.localpaper', $paper->id)->with('message', $this->done('Signed', 'Print it, or save it as a file.'));
    }

    public function paper(Request $request, LocalPages $pages): Response
    {
        $this->open($request, Ability::WriteLocalPapers);

        return Inertia::render('centre/LocalPaper', [...$this->frame($request), 'paper' => $pages->paper($this->named($request, 'localpaper'), $this->centre($request), $this->me($request))]);
    }

    public function takeBack(Request $request, PaperDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::WriteLocalPapers);
        $why = $request->validate(['words' => ['required', 'string', 'min:3', 'max:300']], ['words.*' => 'Write why it is taken back.'])['words'];
        $desk->back($this->named($request, 'localpaper'), $this->plain($why), $this->me($request));

        return back()->with('message', $this->done('Taken back', 'Tell whoever has a copy. Then write a new one.'));
    }

    private function open(Request $request, Ability $ability): void
    {
        $this->allow($request, $ability);
        abort_unless(app(PaperDesk::class)->on($this->centre($request)), 404);
    }

    private function plain(string $words): string
    {
        return str($words)->squish()->toString();
    }
}
