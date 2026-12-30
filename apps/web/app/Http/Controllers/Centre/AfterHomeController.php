<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\AfterHome\AfterDesk;
use App\AfterHome\AfterLine;
use App\AfterHome\AfterPages;
use App\AfterHome\AfterRule;
use App\AfterHome\AfterRuleDesk;
use App\AfterHome\AfterRules;
use App\AfterHome\NextDesk;
use App\AfterHome\NextDoor;
use App\AfterHome\NextPages;
use App\AfterHome\NextReport;
use App\Bills\BillSettings;
use App\Country\Country;
use App\Look\Looks;
use App\Wards\Stay;
use App\Wards\WardGate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator as LaravelValidator;
use Inertia\Inertia;
use Inertia\Response;

/** Some days after going home, for the hospital. */
final class AfterHomeController extends CentreController
{
    private const array KEY = ['key' => ['required', 'uuid']];

    public function index(Request $request, AfterPages $pages): Response
    {
        $this->open($request);

        return Inertia::render('centre/AfterHome', [...$this->frame($request), 'board' => $pages->board($this->centre($request), $this->me($request))]);
    }

    public function show(Request $request, AfterPages $pages): Response
    {
        $this->open($request);

        return Inertia::render('centre/AfterFile', [...$this->frame($request), 'file' => $pages->file($this->named($request, 'stay'), $this->centre($request), $this->me($request)), 'door' => $request->session()->get('door')]);
    }

    public function called(Request $request, AfterDesk $desk): RedirectResponse
    {
        $this->open($request);
        $rule = AfterRule::now() ?? abort(404);
        // Everything that is missing at once.
        $said = Validator::make($request->all(), ['rule' => ['required', 'uuid'], 'answers' => ['present', 'array'], 'who' => ['required', 'string', 'min:2', 'max:100'], 'words' => ['nullable', 'string', 'max:600'], 'agreed' => ['nullable', 'string', 'max:600'], ...self::KEY], ['who.*' => 'Write with whom you talked.', 'words.*' => 'Use at most 600 letters.', 'agreed.*' => 'Use at most 600 letters.'])->after(function (LaravelValidator $v) use ($rule, $request): void {
            foreach (AfterDesk::missing($rule, $request->array('answers')) as $field => $words) {
                $v->errors()->add($field, $words);
            }
        })->validate();
        $look = $desk->called($id = $this->stay($request), $said['rule'], $request->array('answers'), $this->plain($said['who']), $this->plain($said['words'] ?? ''), $this->plain($said['agreed'] ?? ''), $said['key'], $this->me($request));

        return $look ? $this->one($id, 'Written down. A doctor has to look now', 'Tell a doctor by voice. If it is urgent, call an ambulance for this person.') : $this->one($id, 'Written down', 'With your name and the time.');
    }

    public function missed(Request $request, AfterDesk $desk): RedirectResponse
    {
        $this->open($request);
        $said = $request->validate(['words' => ['nullable', 'string', 'max:300'], ...self::KEY], ['words.*' => 'Use at most 300 letters.']);
        $desk->missed($id = $this->stay($request), $this->plain($said['words'] ?? ''), $said['key'], $this->me($request));

        return $this->one($id, 'Nobody took the phone', 'It is written down. Try again later.');
    }

    public function stop(Request $request, AfterDesk $desk): RedirectResponse
    {
        $this->open($request);
        $said = $request->validate(['words' => ['required', 'string', 'min:3', 'max:300'], ...self::KEY], ['words.*' => 'Write why nobody calls any more.']);
        $desk->stop($id = $this->stay($request), $this->plain($said['words']), $said['key'], $this->me($request));

        return $this->one($id, 'Nobody calls any more', 'The reason is written down.');
    }

    /** Words without a worry can be read by everybody of the ward. An answer that worries needs a doctor. */
    public function seen(Request $request, AfterDesk $desk): RedirectResponse
    {
        $this->open($request);
        $worries = AfterLine::query()->where('stay_id', $this->stay($request))->findOrFail((int) $request->route('line'))->body['look'] ?? false;
        $worries && $this->allow($request, Ability::SignHomePages);
        $said = $request->validate(['words' => ['required', 'string', 'min:3', 'max:600'], ...self::KEY], ['words.*' => 'Write what happens now.']);
        $desk->seen($id = $this->stay($request), (int) $request->route('line'), $this->plain($said['words']), $said['key'], $this->me($request));

        return $this->one($id, 'Looked at', 'With your name and the time.');
    }

    public function thing(Request $request, AfterDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::WriteHomePages);
        $said = $request->validate(['name' => ['required', 'string', 'min:2', 'max:120'], 'from' => ['nullable', 'string', 'max:120'], 'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+() -]{3,30}$/'], 'needed' => ['nullable', 'date_format:Y-m-d'], 'back' => ['nullable', 'date_format:Y-m-d', ...($request->filled('needed') ? ['after_or_equal:needed'] : [])], ...self::KEY], ['name.*' => 'Write what this person needs.', 'phone.*' => 'Write a phone number, or leave it empty.', 'needed.*' => 'Choose a day.', 'back.*' => 'Choose a day after the first one, or leave it empty.', 'from.*' => 'Use at most 120 letters.']);
        $desk->thing($id = $this->stay($request), ['name' => $this->plain($said['name']), 'from' => $this->plain($said['from'] ?? ''), 'phone' => $this->plain($said['phone'] ?? ''), 'needed' => $said['needed'] ?? null, 'back' => $said['back'] ?? null], $said['key'], $this->me($request));

        return $this->one($id, 'It stands on the list', 'Nothing was ordered. Somebody still has to arrange it.');
    }

    public function step(Request $request, AfterDesk $desk, AfterRules $rules): RedirectResponse
    {
        $this->open($request, Ability::WriteHomePages);
        $said = $request->validate(['state' => ['required', Rule::in(array_diff(array_keys($rules->steps), ['wanted']))], 'words' => ['nullable', 'string', 'max:300'], ...self::KEY], ['words.*' => 'Use at most 300 letters.']);
        $desk->step($id = $this->stay($request), (int) $request->route('line'), $said['state'], $this->plain($said['words'] ?? ''), $said['key'], $this->me($request));

        return $this->one($id, 'Written down', $rules->steps[$said['state']].'.');
    }

    public function report(Request $request, NextDesk $desk, AfterRules $rules): RedirectResponse
    {
        $this->open($request, Ability::SignHomePages);
        $most = $rules->number('letters');
        $parts = [];

        foreach (array_keys($rules->parts) as $k) {
            $parts["parts.{$k}"] = [in_array($k, ['for', 'done', 'now'], true) ? 'required' : 'nullable', 'string', "max:{$most}"];
        }

        $said = $request->validate(['parts' => ['required', 'array'], ...$parts, 'asks' => ['present', 'array', "max:{$rules->number('asks')}"], 'asks.*.words' => ['required', 'string', 'min:3', 'max:300'], 'asks.*.day' => ['nullable', 'date_format:Y-m-d'], 'name' => ['required', 'string', 'min:2', 'max:120'], 'phone' => ['required', 'string', 'regex:/^[0-9+() -]{3,30}$/'], ...self::KEY],
            ['parts.for.*' => 'Write why this person was here.', 'parts.done.*' => 'Write what was done.', 'parts.now.*' => 'Write how this person went home.', 'parts.*' => "Use at most {$most} letters.", 'asks.*.words.*' => 'Write what the next doctor should do, or take the line out.', 'asks.*.day.*' => 'Choose a day, or leave it empty.', 'name.*' => 'Write whom the next doctor calls here.', 'phone.*' => 'Write a phone number.']);
        $desk->write($id = $this->stay($request), ['parts' => array_map(fn (string $k): string => trim((string) ($said['parts'][$k] ?? '')), array_combine(array_keys($rules->parts), array_keys($rules->parts))), 'asks' => array_values(array_map(fn (array $a): array => ['words' => $this->plain($a['words']), 'day' => $a['day'] ?? null], $said['asks'])), 'contact' => ['name' => $this->plain($said['name']), 'phone' => $this->plain($said['phone'])]], $said['key'], $this->me($request));

        return $this->one($id, 'Saved for the signature', 'Read it once more and sign it. Nobody outside sees it.');
    }

    public function signReport(Request $request, NextDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::SignHomePages);
        $request->validate(['read' => ['accepted']], ['read.*' => 'Read every line first, and tick it.']);
        $id = $this->near($request, NextReport::query()->findOrFail($this->named($request, 'nextreport'))->stay_id);
        $desk->sign($this->named($request, 'nextreport'), $this->centre($request), $this->me($request));

        return $this->one($id, 'Signed', 'Now ask the patient who may read it.');
    }

    /** Before a patient says yes, somebody has read it to this person, or the patient has read it. */
    public function ask(Request $request, NextDesk $desk): RedirectResponse
    {
        $this->open($request);
        $said = $request->validate(['name' => ['required', 'string', 'min:2', 'max:120'], 'practice' => ['required', 'string', 'min:2', 'max:120'], 'phone' => ['required', 'string', 'regex:/^[0-9+() -]{3,30}$/'], ...self::KEY], ['name.*' => 'Write the name of the doctor.', 'practice.*' => 'Write the practice or the clinic.', 'phone.*' => 'Write the phone number of the practice.']);
        $id = $this->near($request, NextReport::query()->findOrFail($this->named($request, 'nextreport'))->stay_id);
        $out = $desk->ask($this->named($request, 'nextreport'), ['name' => $this->plain($said['name']), 'practice' => $this->plain($said['practice']), 'phone' => $this->plain($said['phone'])], $said['key'], $this->centre($request), $this->me($request));

        return $this->one($id, $out ? 'The patient is asked' : 'Now ask the patient', $out ? 'A message went out. The answer stands here.' : 'No message went out. Ask at the bed or by phone, and write the answer here.');
    }

    public function answer(Request $request, NextDesk $desk): RedirectResponse
    {
        $this->open($request);
        $said = $request->validate(['yes' => ['required', 'boolean'], 'by' => ['required', 'string', 'min:2', 'max:100'], 'told' => [Rule::requiredIf($request->boolean('yes')), ...($request->boolean('yes') ? ['accepted'] : [])]], ['yes.*' => 'Choose yes or no.', 'by.*' => 'Write who said it.', 'told.*' => 'This person has to know first what stands in the report.']);
        $id = $this->doorStay($request);
        $door = $desk->answer($this->named($request, 'nextdoor'), $yes = $request->boolean('yes'), $this->plain($said['by']), 'here', $this->me($request));

        return $this->one($id, $yes ? 'The patient said yes' : 'The patient said no', $yes ? "Now make the link for {$door->who['name']}." : 'Nothing goes out. That is all right.');
    }

    public function openDoor(Request $request, NextDesk $desk): RedirectResponse
    {
        $this->open($request);
        $id = $this->doorStay($request);
        $made = $desk->open($door = $this->named($request, 'nextdoor'), $this->centre($request), $this->me($request));

        return to_route('centre.after.one', $id)->with('door', ['id' => $door, ...$made])->with('message', $this->done('The link is ready', 'Send the link, and tell the code by phone. Both are shown only now.'));
    }

    public function stopDoor(Request $request, NextDesk $desk): RedirectResponse
    {
        $this->open($request);
        $id = $this->doorStay($request);
        $desk->stop($this->named($request, 'nextdoor'), 'centre', $this->me($request)->name, $this->me($request));

        return $this->one($id, 'Stopped', 'This doctor cannot open it any more. What was read before was read.');
    }

    public function reply(Request $request, NextDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::SignHomePages);
        $said = $request->validate(['words' => ['required', 'string', 'min:2', 'max:600'], ...self::KEY], ['words.*' => 'Write a short answer.']);
        $id = $this->doorStay($request);
        $desk->reply($this->named($request, 'nextdoor'), (int) $request->route('line'), $this->plain($said['words']), $said['key'], $this->me($request));

        return $this->one($id, 'Answered', 'No message goes out. The other doctor reads it when the page is opened again. Is it urgent? Then call.');
    }

    /** For the hand of the patient, or for a doctor without a computer. */
    public function paper(Request $request, NextPages $pages): Response
    {
        $this->open($request);
        $stay = Stay::query()->with(['patient' => fn ($q) => $q->withoutGlobalScope('real')])->findOrFail($this->stay($request));
        $report = NextPages::signed($stay) ?? abort(404);
        $country = Country::of($this->centre($request)->country);
        $look = app(Looks::class)->of($this->centre($request));

        return Inertia::render('centre/NextPaper', ['back' => "/centre/after-home/{$stay->id}", 'report' => $pages->report($report, $country), 'patient' => ['name' => $stay->patient->name(), 'birthDate' => $stay->patient->birth_date, 'number' => $stay->patient->file_number], 'from' => $stay->in_at?->copy()->setTimezone($country->timezone)->toDateString(), 'gone' => $stay->ended_at?->copy()->setTimezone($country->timezone)->toDateString(), 'paper' => ['centre' => $look->name(), 'look' => $look->front(), 'address' => BillSettings::current()->address]]);
    }

    public function rules(Request $request, AfterPages $pages): Response
    {
        $this->open($request);

        return Inertia::render('centre/AfterRules', [...$this->frame($request), 'page' => $pages->rules($this->centre($request), $this->me($request))]);
    }

    public function saveRule(Request $request, AfterRuleDesk $desk, AfterRules $limits): RedirectResponse
    {
        $this->open($request, Ability::WriteHomePages);
        $n = fn (string $k): int => $limits->number($k);
        $said = $request->validate(['days' => ['required', 'integer', 'min:1', "max:{$n('mostDays')}"], 'tries' => ['required', 'integer', 'min:1', "max:{$n('mostTries')}"], 'readDays' => ['required', 'integer', 'min:1', "max:{$n('mostReadDays')}"], 'questions' => ['required', 'array', 'min:1', "max:{$n('questions')}"], 'questions.*.words' => ['required', 'string', 'min:3', 'max:200'], 'questions.*.look' => ['nullable', 'in:yes,no']],
            ['days.*' => "Write days, from 1 to {$n('mostDays')}.", 'tries.*' => "Write a number from 1 to {$n('mostTries')}.", 'readDays.*' => "Write days, from 1 to {$n('mostReadDays')}.", 'questions.*.words.*' => 'Write a question.', 'questions.*' => 'Write at least one question.']);
        $list = array_values($said['questions']);
        $desk->save(['days' => (int) $said['days'], 'tries' => (int) $said['tries'], 'readDays' => (int) $said['readDays'], 'questions' => array_map(fn (array $q, int $i): array => ['key' => 'q'.($i + 1), 'words' => $this->plain($q['words']), 'look' => (string) ($q['look'] ?? '')], $list, array_keys($list))], $this->me($request));

        return to_route('centre.after.rules')->with('message', $this->done('Saved', 'It counts when a doctor who did not write it has signed it.'));
    }

    public function signRule(Request $request, AfterRuleDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::SignHomePages);
        $request->validate(['read' => ['accepted']], ['read.*' => 'Read every line first, and tick it.']);
        $desk->sign($this->named($request, 'afterrule'), $this->me($request));

        return to_route('centre.after.rules')->with('message', $this->done('Signed', 'It counts from now on.'));
    }

    private function stay(Request $request): string
    {
        return $this->near($request, $this->named($request, 'stay'));
    }

    private function doorStay(Request $request): string
    {
        return $this->near($request, NextReport::query()->findOrFail(NextDoor::query()->findOrFail($this->named($request, 'nextdoor'))->report_id)->stay_id);
    }

    /** Nobody writes about a patient of a ward that is closed for this person. */
    private function near(Request $request, string $stay): string
    {
        Stay::query()->findOrFail($stay);
        abort_unless(app(WardGate::class)->shut($this->centre($request), $this->me($request), 'stay', $stay) === null, 404);

        return $stay;
    }

    private function one(string $id, string $title, string $text): RedirectResponse
    {
        return to_route('centre.after.one', $id)->with('message', $this->done($title, $text));
    }

    private function plain(string $words): string
    {
        return str($words)->squish()->toString();
    }

    private function open(Request $request, Ability $ability = Ability::SeeHomePages): void
    {
        $this->allow($request, $ability);
        abort_unless(app(AfterDesk::class)->on($this->centre($request)), 404);
    }
}
