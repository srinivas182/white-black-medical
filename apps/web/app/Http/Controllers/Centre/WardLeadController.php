<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Country\Country;
use App\WardLead\LeadDesk;
use App\WardLead\LeadLimits;
use App\WardLead\LeadPages;
use App\WardLead\LeadRule;
use App\Wards\WardDuty;
use App\Wards\WardGate;
use App\Wards\WardShift;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** The ward at one look, for the ward manager and the nurses. */
final class WardLeadController extends CentreController
{
    /** Who can count as a nurse. The hospital chooses. */
    private const array ROLES = ['ward-nurse', 'nurse', 'midwife', 'ward-manager', 'clinical-associate', 'emergency-nurse-and-doctor'];

    public function index(Request $request, LeadPages $pages): Response
    {
        $this->open($request, $this->me($request)->may(Ability::LeadWards) ? Ability::LeadWards : Ability::GradeCare);

        return Inertia::render('centre/WardLead', [...$this->frame($request), 'board' => $pages->board($this->centre($request), $this->me($request))]);
    }

    public function who(Request $request, LeadPages $pages): Response
    {
        $this->open($request, Ability::LeadWards);
        $said = $request->validate(self::SLOT);

        return Inertia::render('centre/WardAsk', [...$this->frame($request), 'ask' => $pages->ask($said['ward'], $said['shift'], $said['day'], $this->centre($request), $this->me($request))]);
    }

    public function ask(Request $request, LeadDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::LeadWards);
        $said = $request->validate([...self::SLOT, 'person' => ['required', 'uuid'], 'kind' => ['required', 'in:asked,yes,no'], 'key' => ['required', 'uuid']]);
        $this->near($request, $said['ward']);
        $facts = $desk->asked($said['ward'], $said['shift'], $said['day'], $said['person'], $said['kind'], $said['key'], $this->country($request), $this->me($request));

        return back()->with('message', $said['kind'] === 'yes' ? $this->done('Planned', $facts === '' ? 'This person stands in the plan now.' : $facts) : $this->done('Written down', $said['kind'] === 'no' ? 'Nobody has to say why.' : 'You asked, and wait for an answer.'));
    }

    public function came(Request $request, LeadDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::LeadWards);
        $said = $request->validate(['here' => ['required', 'boolean'], 'key' => ['required', 'uuid']]);
        $this->near($request, WardDuty::query()->findOrFail($id = $this->named($request, 'duty'))->ward_id);
        $desk->came($id, $here = $request->boolean('here'), $said['key'], $this->me($request));

        return $this->board($here ? 'Is here' : 'Not here', $here ? 'This person counts again.' : 'This person does not count for this shift. A reason is not needed here.');
    }

    public function note(Request $request, LeadDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::LeadWards);
        $said = $request->validate([...self::SLOT, 'words' => ['required', 'string', 'min:3', 'max:400'], 'key' => ['required', 'uuid']], ['words.*' => 'Write what you decided, 3 to 400 letters.']);
        $this->near($request, $said['ward']);
        $desk->note($said['ward'], $said['shift'], $said['day'], $this->plain($said['words']), $said['key'], $this->country($request), $this->me($request));

        return $this->board('Written down', 'With your name and the time.');
    }

    public function stay(Request $request, LeadPages $pages): Response
    {
        $this->open($request, $this->me($request)->may(Ability::GradeCare) ? Ability::GradeCare : Ability::LeadWards);

        return Inertia::render('centre/StayRisks', [...$this->frame($request), 'page' => $pages->stay($this->named($request, 'stay'), $this->centre($request), $this->me($request))]);
    }

    public function level(Request $request, LeadDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::GradeCare);
        $said = $request->validate(['level' => ['required', 'string', 'max:8'], 'key' => ['required', 'uuid']], ['level.*' => 'Choose how much care this person needs.']);
        $desk->level($this->named($request, 'stay'), $said['level'], $said['key'], $this->me($request));

        return $this->person($request, 'Written down', 'It counts for the number of nurses now.');
    }

    public function risk(Request $request, LeadDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::GradeCare);
        $said = $request->validate(['risk' => ['required', 'uuid'], 'kind' => ['required', 'in:on,look,off'], 'words' => ['required', 'string', 'min:3', 'max:300'], 'key' => ['required', 'uuid']], ['risk.*' => 'Choose a risk.', 'words.*' => 'Write what you see, 3 to 300 letters.']);
        $desk->risk($this->named($request, 'stay'), $said['risk'], $said['kind'], $this->plain($said['words']), $said['key'], $this->me($request));

        return $this->person($request, ['on' => 'The risk stands at this bed', 'look' => 'Looked at', 'off' => 'The risk is over'][$said['kind']], 'With your name and the time.');
    }

    public function rules(Request $request, LeadPages $pages): Response
    {
        $this->open($request, $this->me($request)->may(Ability::WriteLeadRules) ? Ability::WriteLeadRules : Ability::SignLeadRules);

        return Inertia::render('centre/LeadRules', [...$this->frame($request), 'page' => $pages->rules($this->centre($request), $this->me($request)), 'roles' => self::ROLES]);
    }

    public function care(Request $request, LeadDesk $desk, LeadLimits $limits): RedirectResponse
    {
        $this->open($request, Ability::WriteLeadRules);
        $most = $limits->number('mostPer');
        $said = $request->validate(['levels' => ['required', 'array', 'min:1', "max:{$limits->number('mostLevels')}"], 'levels.*.key' => ['nullable', 'string', 'max:8'], 'levels.*.name' => ['required', 'string', 'min:2', 'max:60', 'distinct:ignore_case'], 'levels.*.words' => ['required', 'string', 'min:3', 'max:300'], 'levels.*.per' => ['present', 'array'], 'roles' => ['required', 'array', 'min:1'], 'roles.*' => [Rule::in(self::ROLES)], ...$this->again($limits)],
            ['levels.*.name.*' => 'Give each level an own short name.', 'levels.*.words.*' => 'Write how somebody knows this level.', 'levels.required' => 'Write at least one level.', 'levels.*' => 'Too many levels.', 'roles.*' => 'Choose who counts.', 'again.*' => 'Write whole hours, or leave it empty.']);
        $shifts = WardShift::query()->where('active', true)->pluck('id')->map(strval(...))->all();
        $shifts === [] && throw ValidationException::withMessages(['levels' => 'Write down the shifts of the hospital first.']);
        $known = array_column(LeadRule::care()?->body['levels'] ?? [], 'key');
        $errors = $levels = [];
        $next = (int) max([0, ...array_map(fn (string $k): int => (int) substr($k, 1), $known)]);

        // The check gives them back in another order when one of them has no key.
        ksort($said['levels']);

        foreach (array_values($said['levels']) as $i => $l) {
            $per = [];

            foreach ($shifts as $s) {
                $n = $l['per'][$s] ?? null;
                is_numeric($n) && (int) $n == $n && $n >= 1 && $n <= $most ? $per[$s] = (int) $n : $errors["levels.{$i}.per.{$s}"] = "A whole number from 1 to {$most}.";
            }

            // A level that stays keeps its key, so nobody has to be asked again.
            $key = in_array($l['key'] ?? null, $known, true) && ! in_array($l['key'], array_column($levels, 'key'), true) ? (string) $l['key'] : 'l'.(++$next);
            $levels[] = ['key' => $key, 'name' => $this->plain($l['name']), 'words' => $this->plain($l['words']), 'per' => $per];
        }

        $errors === [] || throw ValidationException::withMessages($errors);
        $desk->write('care', null, ['levels' => $levels, 'roles' => array_values(array_unique($said['roles'])), 'again' => isset($said['again']) ? (int) $said['again'] : null], $this->me($request));

        return $this->kept('Saved for the signature', 'Somebody else has to read and sign it. Until then nothing changes.');
    }

    public function riskRule(Request $request, LeadDesk $desk, LeadLimits $limits): RedirectResponse
    {
        $this->open($request, Ability::WriteLeadRules);
        $said = $request->validate(['replaces' => ['nullable', 'uuid'], 'name' => ['required', 'string', 'min:2', 'max:60'], 'todo' => ['required', 'array', 'min:1', "max:{$limits->number('mostTodo')}"], 'todo.*' => ['required', 'string', 'min:3', 'max:160'], ...$this->again($limits)], ['name.*' => 'Give the risk a short name.', 'todo.*.*' => 'Write what somebody does, or take the line away.', 'todo.*' => 'Write what somebody does.', 'again.*' => 'Write whole hours, or leave it empty.']);
        $desk->write('risk', $said['replaces'] ?? null, ['name' => $this->plain($said['name']), 'todo' => array_values(array_map($this->plain(...), $said['todo'])), 'again' => isset($said['again']) ? (int) $said['again'] : null], $this->me($request));

        return $this->kept('Saved for the signature', 'Somebody else has to read and sign it.');
    }

    public function sign(Request $request, LeadDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::SignLeadRules);
        $request->validate(['read' => ['accepted']], ['read.*' => 'Read every line and every number first, and tick it.']);
        $desk->sign($this->named($request, 'leadrule'), $this->me($request));

        return $this->kept('Signed', 'It counts from now on.');
    }

    public function off(Request $request, LeadDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::WriteLeadRules);
        $desk->off($this->named($request, 'leadrule'), $this->me($request));

        return $this->kept('Taken away', 'What was written about patients stays written down.');
    }

    private const array SLOT = ['ward' => ['required', 'uuid'], 'shift' => ['required', 'uuid'], 'day' => ['required', 'date_format:Y-m-d']];

    /** @return array<string, list<string>> */
    private function again(LeadLimits $limits): array
    {
        return ['again' => ['nullable', 'integer', 'min:1', "max:{$limits->number('mostAgain')}"]];
    }

    private function near(Request $request, string $ward): void
    {
        abort_unless(app(WardGate::class)->shows($this->centre($request), $this->me($request), $ward), 404);
    }

    private function country(Request $request): Country
    {
        return Country::of($this->centre($request)->country);
    }

    private function board(string $title, string $text): RedirectResponse
    {
        return to_route('centre.wardlead')->with('message', $this->done($title, $text));
    }

    private function person(Request $request, string $title, string $text): RedirectResponse
    {
        return to_route('centre.stayrisks', $this->named($request, 'stay'))->with('message', $this->done($title, $text));
    }

    private function kept(string $title, string $text): RedirectResponse
    {
        return to_route('centre.leadrules')->with('message', $this->done($title, $text));
    }

    private function plain(string $words): string
    {
        return str($words)->squish()->toString();
    }

    private function open(Request $request, Ability $ability): void
    {
        $this->allow($request, $ability);
        abort_unless(app(LeadDesk::class)->on($this->centre($request)), 404);
    }
}
