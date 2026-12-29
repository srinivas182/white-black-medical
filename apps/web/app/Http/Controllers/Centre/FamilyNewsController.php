<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Bills\BillSettings;
use App\Http\Controllers\Patient\FamilyNewsController as Said;
use App\Look\Looks;
use App\Wards\NewsDesk;
use App\Wards\NewsReport;
use App\Wards\Relative;
use App\Wards\Stay;
use App\Wards\WardRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** News for the family, and when people may visit. */
final class FamilyNewsController extends CentreController
{
    public function index(Request $request): Response
    {
        $this->open($request, Ability::SeeStays);

        return Inertia::render('centre/FamilyNews', [...$this->frame($request), 'news' => app(NewsReport::class)->board($this->centre($request), $this->me($request))]);
    }

    public function stay(Request $request): Response
    {
        $this->open($request, Ability::SeeStays);

        return Inertia::render('centre/StayFamily', [...$this->frame($request), 'news' => app(NewsReport::class)->stay($this->named($request, 'stay'), $this->centre($request), $this->me($request))]);
    }

    /** To sign, with a pen. The names stand on it already, the answers do not. */
    public function paper(Request $request): Response
    {
        $this->open($request, Ability::SeeStays);

        return Inertia::render('centre/FamilyPaper', ['paper' => ['centre' => app(Looks::class)->of($this->centre($request))->name(), 'look' => app(Looks::class)->of($this->centre($request))->front(), 'address' => BillSettings::current()->address], 'news' => app(NewsReport::class)->stay($this->named($request, 'stay'), $this->centre($request), $this->me($request))]);
    }

    public function add(Request $request, NewsDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::AdmitPeople, Ability::TellFamily);
        $stay = Stay::query()->findOrFail($this->named($request, 'stay'));
        [$way, $words] = $this->ground($request);
        $desk->add($stay, Said::about($request), Said::topics($request), $way, $words, $this->me($request));

        return $this->back($request, 'Written down', 'Tell this person the code, by voice. It never stands in the message.');
    }

    public function yes(Request $request, NewsDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::AdmitPeople, Ability::TellFamily);
        [$way, $words] = $this->ground($request);
        $desk->yes($this->relative($request), Said::topics($request), $way, $words, $this->me($request));

        return $this->back($request, 'Written down', 'It counts from this moment.');
    }

    public function no(Request $request, NewsDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::AdmitPeople, Ability::TellFamily);
        $desk->no($this->relative($request), $this->me($request));

        return $this->back($request, 'No more news', 'The page of this person is closed now.');
    }

    public function code(Request $request, NewsDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::AdmitPeople, Ability::TellFamily);
        $desk->freshCode($this->relative($request), $this->me($request));

        return $this->back($request, 'There is a new code', 'The old code and the old link do not work any more. The next message brings a new link.');
    }

    public function tell(Request $request, NewsDesk $desk, WardRules $rules): RedirectResponse
    {
        $this->open($request, Ability::TellFamily);
        $said = $request->validate(['people' => ['required', 'array', 'min:1', 'max:20'], 'people.*' => ['uuid'], 'kind' => ['required', Rule::in(array_keys($rules->news))], 'words' => [Rule::requiredIf($request->input('kind') === 'word'), 'nullable', 'string', 'min:3', 'max:240'], 'read' => ['accepted']],
            ['people.*' => 'Choose who gets it.', 'kind.*' => 'Choose what you want to say.', 'words.*' => 'Write 3 to 240 letters.', 'read.*' => 'Read it once more, then tick the box.']);
        $many = $desk->tell($this->named($request, 'stay'), array_values(array_unique($said['people'])), $said['kind'], $said['kind'] === 'word' ? str((string) $said['words'])->squish()->toString() : null, $this->centre($request), $this->me($request));

        return $this->back($request, $many === 1 ? 'One message is on its way' : "{$many} messages are on their way", 'The message says only that there is news. The words stand behind the code.');
    }

    public function times(Request $request, NewsDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::SetVisits);
        $time = ['required', 'date_format:H:i'];
        $said = $request->validate(['ward' => ['nullable', 'uuid'], 'hours' => ['present', 'array', 'max:6'], 'hours.*.days' => ['required', 'array', 'min:1', 'max:7'], 'hours.*.days.*' => ['integer', 'between:1,7'], 'hours.*.from' => $time, 'hours.*.until' => [...$time, 'after:hours.*.from'], 'people' => ['nullable', 'integer', 'between:1,20'], 'words' => ['nullable', 'string', 'max:500']],
            ['hours.*.days.*' => 'Choose the days.', 'hours.*.from.*' => 'Write a time, like 15:00.', 'hours.*.until.*' => 'Write a time after the first one.', 'people.*' => 'Write 1 to 20, or leave it empty.', 'words.*' => 'This is too long.']);
        $hours = [];

        foreach (array_values($said['hours']) as $h) {
            $days = array_values(array_unique(array_map(intval(...), array_values($h['days']))));
            sort($days);
            $hours[] = ['days' => $days, 'from' => (string) $h['from'], 'until' => (string) $h['until']];
        }

        $desk->times($said['ward'] ?? null, $hours, isset($said['people']) ? (int) $said['people'] : null, trim($said['words'] ?? ''), $this->me($request));

        return to_route('centre.familynews')->with('message', $this->done('Saved', 'Patients and their families see it now.'));
    }

    public function addBreak(Request $request, NewsDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::SetVisits);
        $day = ['required', 'date_format:Y-m-d'];
        $said = $request->validate(['ward' => ['nullable', 'uuid'], 'from' => $day, 'until' => $day, 'words' => ['required', 'string', 'min:3', 'max:200']], ['from.*' => 'Choose the first day.', 'until.*' => 'Choose the last day.', 'words.*' => 'Write what is different on these days.']);
        $desk->addBreak($said['ward'] ?? null, $said['from'], $said['until'], trim($said['words']), $this->centre($request), $this->me($request));

        return to_route('centre.familynews')->with('message', $this->done('Saved', 'Families see it two weeks before.'));
    }

    public function breakOff(Request $request, NewsDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::SetVisits);
        $desk->breakOff($this->named($request, 'pause'), $this->me($request));

        return to_route('centre.familynews')->with('message', $this->done('Taken away', 'The usual times count again.'));
    }

    /**
     * Where the yes stands. A word at the bed is not enough: it has to be in writing.
     *
     * @return array{'paper'|'hospital', string}
     */
    private function ground(Request $request): array
    {
        $said = $request->validate(['way' => ['required', Rule::in(['paper', 'hospital'])], 'ground' => ['required', 'string', 'min:5', 'max:300']], ['way.*' => 'Choose who said yes.', 'ground.*' => $request->input('way') === 'hospital' ? 'Write who decided it, and why the patient cannot.' : 'Write where the signed paper lies.']);

        return [$said['way'], str($said['ground'])->squish()->toString()];
    }

    /** Only somebody of this stay. */
    private function relative(Request $request): string
    {
        return Relative::query()->where('stay_id', $this->named($request, 'stay'))->findOrFail($this->named($request, 'relative'))->id;
    }

    private function back(Request $request, string $title, string $text): RedirectResponse
    {
        return to_route('centre.stayfamily', $this->named($request, 'stay'))->with('message', $this->done($title, $text));
    }

    /** One of these abilities is enough. */
    private function open(Request $request, Ability ...$one): void
    {
        abort_unless(array_filter($one, fn (Ability $a): bool => $this->me($request)->may($a)) !== [], 403);
        abort_unless(app(NewsDesk::class)->on($this->centre($request)), 404);
    }
}
