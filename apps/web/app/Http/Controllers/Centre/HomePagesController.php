<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\BeforeOperation\BeforeRules;
use App\Bills\BillSettings;
use App\Country\Country;
use App\GoingHome\HomeDesk;
use App\GoingHome\HomePages;
use App\GoingHome\HomePaper;
use App\GoingHome\HomeRules;
use App\GoingHome\HomeSheet;
use App\GoingHome\HomeSheetDesk;
use App\GoingHome\HomeText;
use App\GoingHome\HomeWords;
use App\Look\Looks;
use App\Wards\Stay;
use App\Wards\WardGate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Going home, for the hospital.
 *
 * @phpstan-import-type Line from HomeText
 */
final class HomePagesController extends CentreController
{
    public function __construct(private readonly HomeRules $rules, private readonly BeforeRules $languages) {}

    public function index(Request $request, HomePages $pages): Response
    {
        $this->open($request);

        return Inertia::render('centre/GoingHome', [...$this->frame($request), 'board' => $pages->board($this->centre($request), $this->me($request))]);
    }

    public function show(Request $request, HomePages $pages): Response
    {
        $this->open($request);

        return Inertia::render('centre/HomeFile', [...$this->frame($request), 'file' => $pages->file($this->named($request, 'stay'), $this->centre($request), $this->me($request))]);
    }

    /** In large letters, to take home. Only a signed page. */
    public function paper(Request $request, HomePages $pages): Response
    {
        $this->open($request);
        $file = $pages->file($this->named($request, 'stay'), $this->centre($request), $this->me($request));
        abort_if($file['paper'] === null, 404);
        $look = app(Looks::class)->of($this->centre($request));

        return Inertia::render('centre/HomePaper', ['file' => $file, 'lang' => $request->string('lang')->toString(), 'emergency' => Country::of($this->centre($request)->country)->emergency, 'paper' => ['centre' => $look->name(), 'look' => $look->front(), 'address' => BillSettings::current()->address]]);
    }

    public function write(Request $request, HomeDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::WriteHomePages);
        $today = Country::of($this->centre($request)->country)->today()->toDateString();
        $said = $request->validate(['sheet' => ['nullable', 'uuid'], 'asksUntil' => ['nullable', 'date_format:Y-m-d', "after_or_equal:{$today}"], 'key' => ['required', 'uuid']], ['asksUntil.*' => 'Choose today or a later day, or leave it empty.']);
        $sheet = ($said['sheet'] ?? null) === null ? null : HomeSheet::query()->whereNotNull('signed_at')->whereKey($said['sheet'])->firstOrFail();
        $lines = $this->lines($request, $sheet->lines ?? [], true, $today);
        $errors = [];
        $kinds = array_column($lines, 'kind');
        in_array('home', $kinds, true) || $errors['home'] = 'Write at least one thing that the patient does at home.';
        array_intersect(['now', 'call'], $kinds) !== [] || $errors['now'] = 'Write at least one warning sign, here or under "Call us the same day if".';
        in_array('contact', $kinds, true) || $errors['contact'] = 'Write whom the patient calls, with a phone number.';
        $errors === [] || throw ValidationException::withMessages($errors);
        $desk->write($id = $this->near($request, $this->named($request, 'stay')), $sheet?->id, $lines, $said['asksUntil'] ?? null, $said['key'], $this->me($request));

        return $this->one($id, 'Saved for the signature', 'A doctor reads and signs it. Before that the patient does not see it.');
    }

    public function sign(Request $request, HomeDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::SignHomePages);
        $request->validate(['read' => ['accepted']], ['read.*' => 'Read every line first, and tick it.']);
        $paper = $this->page($request);
        $out = $desk->sign($paper->id, $this->centre($request), $this->me($request));

        return $this->one($paper->stay_id, 'Signed', $out ? 'The patient got a message and can read it now.' : 'Now talk about it, and give the paper.');
    }

    public function heard(Request $request, HomeDesk $desk): RedirectResponse
    {
        $this->open($request);
        $said = $request->validate(['topic' => ['required', Rule::in(array_keys($this->rules->topics))], 'words' => ['required', 'string', 'min:3', 'max:600'], 'who' => ['required', 'string', 'min:2', 'max:100'], 'right' => ['required', 'boolean'], 'key' => ['required', 'uuid']], ['words.*' => 'Write in short what this person said.', 'who.*' => 'Write who said it, for example the patient or the daughter.', 'right.*' => 'Say if it was clear, or if you explain it once more.']);
        $paper = $this->page($request);
        $desk->heard($paper->id, $said['topic'], $this->plain($said['words']), $this->plain($said['who']), $right = $request->boolean('right'), $said['key'], $this->me($request));

        return $this->one($paper->stay_id, 'Written down', $right ? 'With your name and the time.' : 'Explain it in other words, then hear it once more.');
    }

    public function given(Request $request, HomeDesk $desk): RedirectResponse
    {
        $this->open($request);
        $said = $request->validate(['who' => ['required', 'string', 'min:2', 'max:100'], 'lang' => ['required', 'string', 'max:3'], 'key' => ['required', 'uuid']], ['who.*' => 'Write who took the paper.']);
        $paper = $this->page($request);
        isset(app(HomePages::class)->texts($paper)[$said['lang']]) || abort(404);
        $desk->given($paper->id, $this->plain($said['who']), $said['lang'], $said['key'], $this->me($request));

        return $this->one($paper->stay_id, 'Written down', 'This person has the paper.');
    }

    public function reply(Request $request, HomeDesk $desk): RedirectResponse
    {
        $this->open($request);
        $talked = $request->boolean('talked');
        $said = $request->validate(['talked' => ['boolean'], 'words' => [Rule::requiredIf(! $talked), 'nullable', 'string', 'max:600'], 'key' => ['required', 'uuid']], ['words.*' => 'Write a short answer, or say that you talked about it.']);
        $out = $desk->reply($id = $this->near($request, $this->named($request, 'stay')), (int) $request->route('line'), $talked ? null : $this->plain($said['words'] ?? ''), $said['key'], $this->centre($request), $this->me($request));

        return $this->one($id, $talked ? 'Written down' : 'Answered', $talked ? 'The patient sees that you talked about it.' : ($out ? 'The patient got a message and can read it now.' : 'The patient can read it, but no message went out. Better call.'));
    }

    public function sheets(Request $request, HomePages $pages): Response
    {
        $this->open($request);

        return Inertia::render('centre/HomeSheets', [...$this->frame($request), 'page' => $pages->sheets($this->centre($request), $this->me($request))]);
    }

    public function save(Request $request, HomeSheetDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::WriteHomePages);
        $said = $request->validate(['replaces' => ['nullable', 'uuid'], 'name' => ['required', 'string', 'min:3', 'max:120']], ['name.*' => 'Give it a name, for example the illness or the operation.']);
        $lines = $this->lines($request, [], false, '');
        $lines === [] && throw ValidationException::withMessages(['home' => 'Write at least one line.']);
        $desk->save($said['replaces'] ?? null, $this->plain($said['name']), $lines, $this->me($request));

        return $this->kept('Saved for the signature', 'A doctor who did not write it has to read and sign it.');
    }

    public function signSheet(Request $request, HomeSheetDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::SignHomePages);
        $request->validate(['read' => ['accepted']], ['read.*' => 'Read every line first, and tick it.']);
        $desk->sign($this->named($request, 'homesheet'), $this->me($request));

        return $this->kept('Signed', 'It can be used now. Pages that were signed before stay as they are.');
    }

    public function sheetOff(Request $request, HomeSheetDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::WriteHomePages);
        $desk->off($this->named($request, 'homesheet'), $this->me($request));

        return $this->kept('Taken away', 'Pages that patients have already stay as they are.');
    }

    public function translateSheet(Request $request, HomeSheetDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::WriteHomePages);
        $sheet = HomeSheet::query()->whereNull('off_at')->findOrFail($this->named($request, 'homesheet'));
        [$lang, $body] = $this->words($request, fn (string $lang): array => HomeText::english($sheet->lines, $this->rules->kinds));
        $desk->translate($sheet, $lang, $body, $this->me($request));

        return $this->kept('Saved', 'No patient sees it before somebody else who speaks it has compared both.');
    }

    public function translate(Request $request, HomeSheetDesk $desk, HomePages $pages): RedirectResponse
    {
        $this->open($request, Ability::WriteHomePages);
        $paper = $this->page($request);
        $paper->off_at === null || abort(404);
        [$lang, $body] = $this->words($request, fn (string $lang): array => array_intersect_key(HomeText::english($paper->lines, $this->rules->kinds), array_flip($pages->missing($paper, $lang))));
        $body['en'] === [] && throw ValidationException::withMessages(['lang' => 'This page can be read in this language already.']);
        $desk->translate($paper, $lang, $body, $this->me($request));

        return $this->one($paper->stay_id, 'Saved', 'The patient does not see it before somebody else who speaks it has compared both.');
    }

    public function check(Request $request, HomeSheetDesk $desk): RedirectResponse
    {
        $this->open($request);
        $request->validate(['speaks' => ['accepted'], 'read' => ['accepted']], ['speaks.*' => 'Only somebody who speaks this language well can compare it.', 'read.*' => 'Compare every line first, and tick it.']);

        return $this->after($desk->check($this->named($request, 'homewords'), $this->me($request)), 'Compared', 'It can be read in this language now.');
    }

    public function wordsOff(Request $request, HomeSheetDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::WriteHomePages);

        return $this->after($desk->wordsOff($this->named($request, 'homewords'), $this->me($request)), 'Taken away', 'It is read in the other languages.');
    }

    /**
     * Lines from the browser. A line of the sheet keeps its key, so the compared words of the sheet still fit it.
     *
     * @param  list<Line>  $known
     * @return list<Line>
     */
    private function lines(Request $request, array $known, bool $patient, string $today): array
    {
        $most = $this->rules->number('mostLines');
        $letters = $this->rules->number('letters');
        $kinds = $patient ? array_keys($this->rules->kinds) : array_values(array_diff(array_keys($this->rules->kinds), ['next', 'contact']));
        $said = $request->validate(['lines' => ['present', 'array', "max:{$most}"], 'lines.*.key' => ['nullable', 'string', 'max:8'], 'lines.*.kind' => ['required', Rule::in($kinds)], 'lines.*.words' => ['required', 'string', 'min:2', "max:{$letters}"],
            'lines.*.day' => ['exclude_unless:lines.*.kind,next', 'required', 'date_format:Y-m-d', ...($patient ? ["after_or_equal:{$today}"] : [])], 'lines.*.time' => ['exclude_unless:lines.*.kind,next', 'nullable', 'date_format:H:i'], 'lines.*.phone' => ['exclude_unless:lines.*.kind,contact', 'required', 'string', 'max:20', 'regex:/^\+?[0-9][0-9 ()-]{2,}$/']],
            ['lines.*.words.*' => "Write this line, 2 to {$letters} letters, or take it away.", 'lines.*.day.*' => 'Choose the day.', 'lines.*.time.*' => 'Write a time like 14:30, or leave it empty.', 'lines.*.phone.*' => 'Write a phone number that somebody answers.', 'lines.max' => "At most {$most} lines. A short page is read."]);
        $of = array_column($known, 'kind', 'key');
        $out = [];
        $n = 0;

        ksort($said['lines']);

        foreach (array_values($said['lines']) as $l) {
            $key = (string) ($l['key'] ?? '');
            $kind = (string) $l['kind'];
            // Only a key of this sheet, for the same part, and only once.
            ($of[$key] ?? null) === $kind && ! in_array($key, array_column($out, 'key'), true) || $key = ($patient ? 'p' : 's').(++$n);
            $out[] = ['key' => $key, 'kind' => $kind, 'words' => $this->plain((string) $l['words']), ...($kind === 'next' ? ['day' => (string) $l['day'], 'time' => $l['time'] ?? null] : []), ...($kind === 'contact' ? ['phone' => $this->plain((string) $l['phone'])] : [])];
        }

        return $out;
    }

    /**
     * All or nothing. Half a page in the own language is worse than none.
     *
     * @param  \Closure(string): array<string, string>  $english
     * @return array{string, array{en: array<string, string>, words: array<string, string>}}
     */
    private function words(Request $request, \Closure $english): array
    {
        $said = $request->validate(['lang' => ['required', Rule::in(array_diff(array_keys($this->languages->languages), ['en']))], 'words' => ['present', 'array', 'max:80'], 'words.*' => ['nullable', 'string', 'max:800']], ['lang.*' => 'Choose a language.', 'words.*' => 'At most 800 letters.']);
        $en = $english($said['lang']);
        $words = $errors = [];

        foreach ($en as $key => $line) {
            // A dot inside a key would be read as a step into a list.
            $mine = $this->plain((string) ($said['words'][str_replace('.', '_', $key)] ?? ''));
            $mine === '' ? $errors['words.'.str_replace('.', '_', $key)] = 'This is still missing in this language.' : $words[$key] = $mine;
        }

        $errors === [] || throw ValidationException::withMessages($errors);

        return [$said['lang'], ['en' => $en, 'words' => $words]];
    }

    private function page(Request $request): HomePaper
    {
        $paper = HomePaper::query()->findOrFail($this->named($request, 'homepaper'));
        $this->near($request, $paper->stay_id);

        return $paper;
    }

    /** With the rule for wards nobody writes for a ward where this person does not work now. */
    private function near(Request $request, string $stay): string
    {
        abort_unless(app(WardGate::class)->shut($this->centre($request), $this->me($request), 'stay', Stay::query()->findOrFail($stay)->id) === null, 404);

        return $stay;
    }

    private function after(HomeWords $words, string $title, string $text): RedirectResponse
    {
        return $words->paper_id === null ? $this->kept($title, $text) : $this->one(HomePaper::query()->findOrFail($words->paper_id)->stay_id, $title, $text);
    }

    private function one(string $stay, string $title, string $text): RedirectResponse
    {
        return to_route('centre.gohome.one', $stay)->with('message', $this->done($title, $text));
    }

    private function kept(string $title, string $text): RedirectResponse
    {
        return to_route('centre.gohome.sheets')->with('message', $this->done($title, $text));
    }

    private function plain(string $words): string
    {
        return str($words)->squish()->toString();
    }

    private function open(Request $request, Ability $ability = Ability::SeeHomePages): void
    {
        $this->allow($request, $ability);
        abort_unless(app(HomeDesk::class)->on($this->centre($request)), 404);
    }
}
