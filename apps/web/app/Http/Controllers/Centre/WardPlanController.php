<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\WardPlan\WardPlanDesk;
use App\WardPlan\WardPlanPages;
use App\WardPlan\WardPlanRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Ward by ward: a day for each, champions in every shift, and what still stands in the way. */
final class WardPlanController extends CentreController
{
    public function index(Request $request, WardPlanPages $pages): Response
    {
        $this->open($request);

        return Inertia::render('centre/WardsLive', [...$this->frame($request), 'plan' => $pages->all($this->centre($request), $this->me($request))]);
    }

    public function show(Request $request, WardPlanPages $pages): Response
    {
        $this->open($request);

        return Inertia::render('centre/WardPlanOne', [...$this->frame($request), 'page' => $pages->one($this->ward($request), $this->centre($request), $this->me($request))]);
    }

    public function list(Request $request, WardPlanDesk $desk, WardPlanRules $rules): RedirectResponse
    {
        $this->open($request, Ability::RunPilot);
        $most = $rules->number('mostReady');
        $said = $request->validate(['lines' => ['required', 'array', "max:{$most}"], 'lines.*.key' => ['nullable', 'string', 'max:20'], 'lines.*.words' => ['required', 'string', 'min:3', 'max:160']], ['lines.required' => 'Write at least one thing.', 'lines.max' => "At most {$most} things.", 'lines.*.words.*' => 'Write 3 to 160 letters.']);
        $desk->list(array_values(array_map(fn (array $l): array => ['key' => $l['key'] ?? null, 'words' => $this->plain((string) $l['words'])], $said['lines'])), $this->centre($request), $this->me($request));

        return to_route('centre.wardplan')->with('message', $this->done('The list counts for every ward', 'What has new words has to be ticked again.'));
    }

    public function tick(Request $request, WardPlanDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::RunPilot);
        $said = $request->validate(['ready' => ['required', 'string', 'max:20'], 'done' => ['required', 'boolean']]);
        $desk->tick($this->ward($request), $said['ready'], (bool) $said['done'], $this->centre($request), $this->me($request));

        return back();
    }

    public function date(Request $request, WardPlanDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::RunPilot);
        $said = $request->validate(['on' => ['required', 'date_format:Y-m-d'], 'doctor' => ['required', 'uuid'], 'nurse' => ['required', 'uuid'], 'why' => ['nullable', 'string', 'min:3', 'max:300'], 'key' => ['required', 'uuid']], ['on.*' => 'Choose the day.', 'doctor.*' => 'Choose a doctor.', 'nurse.*' => 'Choose a nurse.', 'why.*' => 'Write 3 to 300 letters.']);
        $desk->date($ward = $this->ward($request), ['on' => $said['on'], 'doctor' => $said['doctor'], 'nurse' => $said['nurse'], 'why' => $this->plain($said['why'] ?? '') ?: null, 'key' => $said['key']], $this->centre($request), $this->me($request));

        return $this->to($ward, 'The day is written down', 'Tell the ward, and both leads.');
    }

    public function noDate(Request $request, WardPlanDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::RunPilot);
        $desk->noDate($ward = $this->ward($request), $this->words($request, 'words', 300, 'Write why there is no day any more.'), $this->centre($request), $this->me($request));

        return $this->to($ward, 'This ward has no day now', 'Tell the ward. The list stays as it is.');
    }

    public function champion(Request $request, WardPlanDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::RunPilot);
        $said = $request->validate(['who' => ['required', 'uuid'], 'shift' => ['required', 'uuid']], ['who.*' => 'Choose a person.', 'shift.*' => 'Choose a shift.']);
        $desk->champion($ward = $this->ward($request), $said['who'], $said['shift'], $this->centre($request), $this->me($request));

        return $this->to($ward, 'The name stands here', 'It counts when this person has said yes on this page.');
    }

    public function champ(Request $request, WardPlanDesk $desk): RedirectResponse
    {
        $this->open($request);
        $yes = $request->route('step') === 'yes';
        $desk->champ($this->named($request, 'champion'), $yes, $this->centre($request), $this->me($request));

        return back()->with('message', $yes ? $this->done('Thank you', 'Colleagues see your name now, and ask you first.') : $this->done('Done', 'The name is gone from the list.'));
    }

    public function ask(Request $request, WardPlanDesk $desk, WardPlanRules $rules): RedirectResponse
    {
        $this->open($request);
        $words = $this->words($request, 'words', $rules->number('words'), 'Write your question, without the name of a patient.');
        $desk->ask($this->ward($request), $words, $request->validate(['key' => ['required', 'uuid']])['key'], $this->centre($request), $this->me($request));

        return back()->with('message', $this->done('Your question is there', 'A champion answers it here. Can it not wait? Go to a person.'));
    }

    public function answer(Request $request, WardPlanDesk $desk, WardPlanRules $rules): RedirectResponse
    {
        $this->open($request);
        $desk->answer($this->named($request, 'wardquestion'), $this->words($request, 'words', $rules->number('words'), 'Write the answer, without the name of a patient.'), $this->centre($request), $this->me($request));

        return back()->with('message', $this->done('Answered', 'All wards can read it now.'));
    }

    public function sign(Request $request, WardPlanDesk $desk): RedirectResponse
    {
        $this->open($request);
        $said = $request->validate(['print' => ['required', 'string', 'size:64'], 'words' => ['required', 'string', 'min:10', 'max:500']], ['words.*' => 'Write in your own words what you looked at, and what you think.']);
        $desk->sign($ward = $this->ward($request), $said['print'], $this->plain($said['words']), $this->centre($request), $this->me($request));

        return $this->to($ward, 'Your name stands under it', 'It opens nothing by itself.');
    }

    public function begin(Request $request, WardPlanDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::RunPilot);
        $desk->begin($ward = $this->ward($request), $this->centre($request), $this->me($request));

        return $this->to($ward, 'This ward works with it now', 'Say it aloud on the ward, and at each handover today.');
    }

    public function away(Request $request, WardPlanDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::RunPilot);
        $desk->back($ward = $this->ward($request), $this->words($request, 'words', 300, 'Write why the ward goes back.'), $this->centre($request), $this->me($request));

        return $this->to($ward, 'The ward works as before again', 'Tell everybody on the ward now. For a new day, both leads look again.');
    }

    private function ward(Request $request): string
    {
        return $this->named($request, 'ward');
    }

    private function words(Request $request, string $name, int $most, string $ask): string
    {
        return $this->plain($request->validate([$name => ['required', 'string', 'min:3', "max:{$most}"]], ["{$name}.*" => $ask])[$name]);
    }

    private function to(string $ward, string $title, string $text): RedirectResponse
    {
        return to_route('centre.wardplan.one', $ward)->with('message', $this->done($title, $text));
    }

    private function plain(string $words): string
    {
        return str($words)->squish()->toString();
    }

    private function open(Request $request, ?Ability $ability = null): void
    {
        $this->me($request)->may($ability ?? Ability::ComparePilot) || $this->allow($request, Ability::RunPilot);
        abort_unless(app(WardPlanDesk::class)->on($this->centre($request)), 404);
    }
}
