<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Care\Measures;
use App\Country\Country;
use App\Quality\QualityReport;
use App\WardPilot\PilotDesk;
use App\WardPilot\PilotPages;
use App\WardPilot\PilotRules;
use App\WardPilot\WardPilot;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** One ward beside its old system: a talk each day, charts compared by two people, two leads who sign. */
final class WardPilotController extends CentreController
{
    public function index(Request $request, PilotPages $pages): Response
    {
        $this->open($request);
        $id = $request->route('wardpilot') === null ? null : $this->named($request, 'wardpilot');

        return Inertia::render('centre/WardPilot', [...$this->frame($request), 'board' => $pages->board($id, $this->centre($request), $this->me($request)), 'gives' => app(PilotDesk::class)->gives($this->centre($request))]);
    }

    public function plan(Request $request, PilotDesk $desk, PilotRules $rules): RedirectResponse
    {
        $this->open($request, Ability::RunPilot);
        $n = $rules->number(...);
        $said = $request->validate(['ward' => ['required', 'uuid'], 'system' => ['required', 'string', 'min:2', 'max:80'], 'from' => ['required', 'date_format:Y-m-d'], 'least' => ['required', 'integer', "between:1,{$n('mostLeast')}"], 'minutes' => ['required', 'integer', "between:0,{$n('mostMinutes')}"], 'ready' => ['required', 'array', "max:{$n('mostReady')}"], 'ready.*' => ['required', 'string', 'min:3', 'max:160', 'distinct'], 'words' => ['required', 'string', 'min:3', 'max:200'], 'doctor' => ['required', 'uuid'], 'nurse' => ['required', 'uuid'], 'key' => ['required', 'uuid']],
            ['ward.*' => 'Choose a ward.', 'system.*' => 'Write the name of the old system.', 'from.*' => 'Choose the first day.', 'least.*' => "Write 1 to {$n('mostLeast')} charts.", 'minutes.*' => "Write 0 to {$n('mostMinutes')} minutes.", 'ready.required' => 'Write at least one thing that has to be ready.', 'ready.*' => 'Write 3 to 160 letters, each thing once.', 'words.*' => 'Write who decided it.', 'doctor.*' => 'Choose the lead of the doctors.', 'nurse.*' => 'Choose the lead of the nurses.']);
        $pilot = $desk->plan(['ward' => (string) $said['ward'], 'from' => (string) $said['from'], 'doctor' => (string) $said['doctor'], 'nurse' => (string) $said['nurse'], 'key' => (string) $said['key'], 'system' => $this->plain($said['system']), 'least' => (int) $said['least'], 'minutes' => (int) $said['minutes'], 'ready' => array_values(array_map($this->plain(...), $said['ready'])), 'words' => $this->plain($said['words'])], $this->centre($request), $this->me($request));

        return $this->to($pilot->id, 'The pilot is planned', 'Now tick what is ready. Nothing has begun yet.');
    }

    public function tick(Request $request, PilotDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::RunPilot);
        $said = $request->validate(['ready' => ['required', 'string', 'max:20'], 'done' => ['required', 'boolean']]);
        $desk->tick($this->id($request), $said['ready'], (bool) $said['done'], $this->me($request));

        return back();
    }

    public function begin(Request $request, PilotDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::RunPilot);
        $desk->begin($id = $this->id($request), $this->centre($request), $this->me($request));

        return $this->to($id, 'The pilot has begun', 'The old system leads. Talk together today.');
    }

    public function longer(Request $request, PilotDesk $desk, PilotRules $rules): RedirectResponse
    {
        $this->open($request, Ability::RunPilot);
        $desk->longer($id = $this->id($request), $this->centre($request), $this->me($request));

        return $this->to($id, "{$rules->number('days')} more days", 'Tell the ward, and why.');
    }

    public function stop(Request $request, PilotDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::RunPilot);
        $desk->stop($id = $this->id($request), $this->words($request, 'Write why it is stopped.'), $this->me($request));

        return $this->to($id, 'The pilot is stopped', 'Tell the ward now: only the old system counts.');
    }

    public function talking(Request $request, PilotDesk $desk, PilotPages $pages): Response
    {
        $this->open($request, Ability::ComparePilot);

        return Inertia::render('centre/WardPilotTalk', [...$this->frame($request), 'talk' => $pages->talk($desk->running($this->id($request)), Country::of($this->centre($request)->country), $this->me($request))]);
    }

    public function talk(Request $request, PilotDesk $desk, PilotRules $rules): RedirectResponse
    {
        $this->open($request, Ability::ComparePilot);
        $said = $request->validate(['people' => ['required', 'array', 'max:60'], 'people.*' => ['uuid', 'distinct'], 'points' => ['present', 'array', "max:{$rules->number('mostPoints')}"], 'points.*.kind' => ['required', Rule::in(array_keys($rules->points))], 'points.*.words' => ['required', 'string', 'min:3', 'max:300'], 'go' => ['required', Rule::in(['on', 'pause'])], 'words' => ['nullable', 'required_if:go,pause', 'string', 'min:3', 'max:300'], 'seconds' => ['required', 'integer', 'between:0,20000'], 'key' => ['required', 'uuid']],
            ['people.*' => 'Choose who was there.', 'points.*.words.*' => 'Write 3 to 300 letters, or leave it empty.', 'go.*' => 'Say if it goes on.', 'words.*' => 'Write why it is paused.']);
        $desk->talk($id = $this->id($request), ['people' => array_values($said['people']), 'points' => array_values(array_map(fn (array $p): array => ['kind' => (string) $p['kind'], 'words' => $this->plain((string) $p['words'])], $said['points'])), 'go' => $said['go'], 'words' => $said['go'] === 'pause' ? $this->plain((string) $said['words']) : null, 'seconds' => (int) $said['seconds'], 'key' => $said['key']], $this->centre($request), $this->me($request));

        return $said['go'] === 'pause' ? $this->to($id, 'The pilot is paused', 'Tell everybody now: only the old system counts.') : $this->to($id, 'Written down', 'Have a good day. The next talk is tomorrow.');
    }

    public function type(Request $request, PilotDesk $desk, PilotPages $pages): Response
    {
        $this->open($request, Ability::ComparePilot);
        $pilot = $desk->running($this->id($request));

        return Inertia::render('centre/WardPilotType', [...$this->frame($request), 'sheet' => $pages->blank($pilot, $desk->stay($pilot, $this->named($request, 'pilotstay'), $this->centre($request), $this->me($request)), Country::of($this->centre($request)->country))]);
    }

    public function chart(Request $request, PilotDesk $desk, PilotRules $rules, Measures $measures): RedirectResponse
    {
        $this->open($request, Ability::ComparePilot);
        $kinds = $measures->all;
        $said = $request->validate(['day' => ['required', 'date_format:Y-m-d'], 'lines' => ['required', 'array', "max:{$rules->number('mostLines')}"], 'lines.*.kind' => ['required', Rule::in([...array_keys($kinds), 'given', 'allergy'])], 'lines.*.words' => ['nullable', 'string', 'max:120'], 'lines.*.value' => ['nullable', 'string', 'max:20'], 'lines.*.at' => ['nullable', 'date_format:H:i'], 'all' => ['nullable', 'boolean'], 'key' => ['required', 'uuid']],
            ['day.*' => 'Choose the day.', 'lines.required' => 'Write what stands in the old chart.', 'lines.max' => 'Too many lines.', 'lines.*.kind.*' => 'Choose what it is.', 'lines.*.at.*' => 'Write the time, for example 08:15.']);
        $zone = Country::of($this->centre($request)->country)->timezone;
        $errors = $lines = [];

        foreach (array_values($said['lines']) as $i => $l) {
            $kind = (string) $l['kind'];
            $words = $this->plain((string) ($l['words'] ?? ''));
            $value = str_replace([',', ' '], ['.', ''], (string) ($l['value'] ?? ''));
            $m = $kinds[$kind] ?? null;
            $m !== null && (! is_numeric($value) || (float) $value < $m['min'] || (float) $value > $m['max']) && $errors["lines.{$i}.value"] = "A number from {$m['min']} to {$m['max']}.";
            $kind === 'given' && ! isset($rules->given[$value]) && $errors["lines.{$i}.value"] = 'Choose what happened.';
            $m === null && mb_strlen($words) < 2 && $errors["lines.{$i}.words"] = $kind === 'given' ? 'Write name and strength.' : 'Write what stands there.';
            $kind !== 'allergy' && ! isset($l['at']) && $errors["lines.{$i}.at"] = 'Write the time, for example 08:15.';
            $lines[] = ['kind' => $kind, 'words' => $m === null ? $words : '', 'value' => $kind === 'given' ? ($rules->given[$value] ?? '') : ($kind === 'allergy' ? '' : $value), 'at' => $kind === 'allergy' || ! isset($l['at']) ? null : Carbon::parse("{$said['day']} {$l['at']}", $zone)->getTimestamp()];
        }

        // All at once, so that nobody is sent back twice.
        $request->boolean('all') || $errors['all'] = 'Look once more, then tick this. What is left out here looks like a mistake there.';
        $errors === [] || throw ValidationException::withMessages($errors);
        $chart = $desk->chart($this->id($request), $this->named($request, 'pilotstay'), $said['day'], $lines, $said['key'], $this->centre($request), $this->me($request));

        return to_route('centre.pilotchart', $chart->id)->with('message', $this->done('Both charts stand side by side', 'Now somebody else says why something is different.'));
    }

    public function show(Request $request, PilotDesk $desk, PilotPages $pages): Response
    {
        $this->open($request);

        return Inertia::render('centre/WardPilotChart', [...$this->frame($request), 'file' => $pages->chart($desk->find($this->named($request, 'pilotchart'), $this->centre($request), $this->me($request)), Country::of($this->centre($request)->country), $this->me($request)), 'gives' => $desk->gives($this->centre($request)), 'team' => app(QualityReport::class)->team(), 'mayGive' => $this->me($request)->may(Ability::RunPilot)]);
    }

    public function answer(Request $request, PilotDesk $desk, PilotRules $rules): RedirectResponse
    {
        $this->open($request, Ability::ComparePilot);
        $said = $request->validate(['line' => ['required', 'integer', 'between:0,1000'], 'reason' => ['required', Rule::in(array_keys($rules->reasons))], 'care' => ['required', 'boolean'], 'words' => ['nullable', 'string', 'min:3', 'max:300'], 'key' => ['required', 'uuid']], ['reason.*' => 'Choose why.', 'care.*' => 'Say if it could have harmed.', 'words.*' => 'Write 3 to 300 letters.']);
        $care = (bool) $said['care'];
        $desk->answer($id = $this->named($request, 'pilotchart'), (int) $said['line'], $said['reason'], $care, $this->plain((string) ($said['words'] ?? '')) ?: null, $said['key'], $this->centre($request), $this->me($request));

        return to_route('centre.pilotchart', $id)->with('message', $care ? $this->done('Written down', 'Tell the doctor of this patient now. Then a lead looks at it today.') : $this->done('Written down', $rules->reasons[$said['reason']]['breaks'] ? 'It stays open until it is repaired.' : 'This line is explained.'));
    }

    public function give(Request $request, PilotDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::RunPilot);
        $today = Country::of($this->centre($request)->country)->today()->toDateString();
        $said = $request->validate(['step' => ['required', 'string', 'max:20'], 'title' => ['required', 'string', 'min:3', 'max:300'], 'who' => ['required', 'uuid'], 'due' => ['required', 'date_format:Y-m-d', "after_or_equal:{$today}"], 'key' => ['required', 'uuid']], ['title.*' => 'Say what has to be done.', 'who.*' => 'Choose who does it.', 'due.*' => 'Choose a day from today on.']);
        $desk->give($this->id($request), $said['step'], $this->plain($said['title']), $said['who'], $said['due'], $said['key'], $this->centre($request), $this->me($request));

        return back()->with('message', $this->done('The task is given', 'It stands under Quality. When it is done, somebody else looks at it.'));
    }

    public function look(Request $request, PilotDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::RunPilot);
        $said = $request->validate(['step' => ['required', 'string', 'max:20'], 'fine' => ['required', 'boolean'], 'words' => ['nullable', 'required_if:fine,false', 'string', 'min:3', 'max:300']], ['words.*' => 'Write what is still missing.']);
        $fine = (bool) $said['fine'];
        $desk->look($this->id($request), $said['step'], $fine, $this->plain((string) ($said['words'] ?? '')), $this->me($request));

        return back()->with('message', $fine ? $this->done('It is repaired', 'Compare one more chart, to see if it holds.') : $this->done('Not yet', 'The same person goes on with it.'));
    }

    public function sign(Request $request, PilotDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::ComparePilot);
        $said = $request->validate(['print' => ['required', 'string', 'size:64'], 'words' => ['required', 'string', 'min:10', 'max:500']], ['words.*' => 'Write in your own words what you looked at, and what you think.']);
        $desk->sign($id = $this->id($request), $said['print'], $this->plain($said['words']), $this->centre($request), $this->me($request));

        return $this->to($id, 'Your name stands under it', 'It opens nothing. Your hospital decides what happens next.');
    }

    public function paper(Request $request, PilotPages $pages): Response
    {
        $this->open($request);

        return Inertia::render('centre/WardPilotPaper', [...$this->frame($request), 'paper' => $pages->paper(WardPilot::query()->findOrFail($this->id($request)), $this->centre($request), $this->me($request))]);
    }

    private function id(Request $request): string
    {
        return $this->named($request, 'wardpilot');
    }

    private function words(Request $request, string $ask): string
    {
        return $this->plain($request->validate(['words' => ['required', 'string', 'min:3', 'max:300']], ['words.*' => $ask])['words']);
    }

    private function to(string $id, string $title, string $text): RedirectResponse
    {
        return to_route('centre.pilot.one', $id)->with('message', $this->done($title, $text));
    }

    private function plain(string $words): string
    {
        return str($words)->squish()->toString();
    }

    private function open(Request $request, ?Ability $ability = null): void
    {
        $this->me($request)->may($ability ?? Ability::ComparePilot) || $this->allow($request, $ability ?? Ability::RunPilot);
        abort_unless(app(PilotDesk::class)->on($this->centre($request)), 404);
    }
}
