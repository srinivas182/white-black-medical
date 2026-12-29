<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Country\Country;
use App\Http\Requests\ScriptRequest;
use App\Look\Looks;
use App\Patients\Patient;
use App\Repeats\AskDesk;
use App\Repeats\RepeatReport;
use App\Scripts\Prescription;
use App\Scripts\ScriptCode;
use App\Scripts\ScriptDesk;
use App\Scripts\ScriptQuestion;
use App\Scripts\ScriptReport;
use App\Scripts\ScriptRules;
use App\Scripts\ScriptWarnings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Prescriptions of a centre. Three pages for the website, all other answers serve website and app. */
final class ScriptsController extends CentreController
{
    public function index(Request $request, ScriptReport $report): Response
    {
        $this->allow($request, Ability::SeeScripts);

        return Inertia::render('centre/Scripts', [...$this->frame($request), ...$report->page($this->centre($request)), 'mayWrite' => $this->me($request)->may(Ability::Prescribe)]);
    }

    public function write(Request $request, ScriptReport $report): Response
    {
        $this->allow($request, Ability::Prescribe);

        $ask = $request->query('ask');

        return Inertia::render('centre/Prescribe', [...$this->frame($request), 'form' => $report->form($this->patient($request), $this->centre($request), $this->me($request)), 'start' => $this->start($request, is_string($ask) ? $ask : null)]);
    }

    public function show(Request $request, ScriptReport $report, Looks $looks): Response
    {
        $script = $this->script($request);

        return Inertia::render('centre/Script', [...$this->frame($request), 'file' => $report->file($script, $this->centre($request), $this->me($request)), 'patientId' => $script->patient_id, 'picture' => ScriptCode::picture($script->code), 'paper' => $looks->of($this->centre($request))->front(), 'mayWrite' => $this->me($request)->may(Ability::Prescribe)]);
    }

    /** For the app: all of the centre, or of one patient. */
    public function list(Request $request, ScriptReport $report): JsonResponse
    {
        $this->allow($request, Ability::SeeScripts);
        $patient = $request->query('patient');

        return response()->json([...$report->page($this->centre($request), is_string($patient) ? Patient::query()->findOrFail($patient)->id : null), 'mayWrite' => $this->me($request)->may(Ability::Prescribe)]);
    }

    public function read(Request $request, ScriptReport $report): JsonResponse
    {
        return response()->json(['file' => $report->file($this->script($request), $this->centre($request), $this->me($request)), 'mayWrite' => $this->me($request)->may(Ability::Prescribe)]);
    }

    public function form(Request $request, ScriptReport $report): JsonResponse
    {
        $this->allow($request, Ability::Prescribe);

        $ask = $request->query('ask');

        return response()->json(['form' => $report->form($this->patient($request), $this->centre($request), $this->me($request)), 'start' => $this->start($request, is_string($ask) ? $ask : null)]);
    }

    public function register(Request $request, ScriptDesk $desk): JsonResponse
    {
        // Whoever signs medicines on a ward needs the same numbers.
        $this->allow($request, $this->me($request)->may(Ability::OrderStayMedicines) ? Ability::OrderStayMedicines : Ability::Prescribe);
        $data = $request->validate(['qualification' => ['required', 'string', 'min:2', 'max:80'], 'registration' => ['required', 'string', 'regex:/'.Country::here()->offices['council']['pattern'].'/'], 'practice' => ['nullable', 'string', 'regex:/^[0-9]{5,9}$/'], 'credential' => ['nullable', 'string', 'max:200']],
            ['qualification.*' => 'Type your qualification, for example MBChB.', 'registration.*' => 'Type your number at the '.Country::here()->offices['council']['name'].', for example '.Country::here()->offices['council']['example'].'.', 'practice.*' => 'A practice number has only figures. You can leave it empty.', 'credential.*' => 'This is too long.']);
        $desk->register(['qualification' => trim($data['qualification']), 'registration' => strtoupper(trim($data['registration'])), 'practice' => $data['practice'] ?? '', 'credential' => trim($data['credential'] ?? '')], $this->me($request));

        return response()->json(['message' => $this->done('Saved', 'These numbers stand on every new prescription of yours.')]);
    }

    public function check(ScriptRequest $request, ScriptWarnings $warnings): JsonResponse
    {
        $this->allow($request, Ability::Prescribe);

        return response()->json(['warnings' => $warnings->look($request->items(), $request->string('allergies')->toString(), $request->string('takes')->toString()), 'checker' => $warnings->checker()]);
    }

    public function store(ScriptRequest $request, ScriptDesk $desk): JsonResponse
    {
        $this->allow($request, Ability::Prescribe);
        $ask = $request->validated('ask');
        $asks = app(AskDesk::class);
        // Signed twice by a second tap: then the question is closed already, and that is fine.
        is_string($ask) && ! Prescription::query()->where('key', $request->validated('key'))->exists() && $asks->open($ask, $this->patient($request));
        $signed = $desk->sign($this->patient($request), $request->script(), $this->centre($request), $this->me($request));

        if (is_array($signed)) {
            return response()->json(['signed' => null, 'warnings' => $signed, 'message' => ['kind' => 'stopped', 'title' => 'Look at the warnings', 'text' => 'Change the medicine, or write why it is right.']]);
        }

        is_string($ask) && $asks->signed($ask, $signed, $this->centre($request), $this->me($request));

        return response()->json(['signed' => $signed->id, 'warnings' => [], 'message' => $signed->signed === 'paper' ? $this->done('Ready to print', 'It counts when you have signed the paper by hand.') : $this->done('Signed', 'The patient sees the code in the app and can go to any pharmacy.')]);
    }

    public function stop(Request $request, ScriptRules $rules, ScriptDesk $desk): JsonResponse
    {
        $this->allow($request, Ability::Prescribe);
        $because = $request->validate(['because' => ['required', Rule::in($rules->keys('stops'))]], ['because.*' => 'Choose why you stop it.'])['because'];
        $desk->stop($this->script($request), $because, $this->centre($request), $this->me($request));

        return response()->json(['message' => $this->done('Stopped', 'No pharmacy can give the rest of it. Tell the patient too.')]);
    }

    public function answer(Request $request, ScriptDesk $desk): JsonResponse
    {
        $this->allow($request, Ability::Prescribe);
        $words = $request->validate(['words' => ['required', 'string', 'min:2', 'max:500']], ['words.*' => 'Write an answer.'])['words'];
        $desk->answer(ScriptQuestion::query()->with('prescription')->findOrFail($this->part($request, 'question')), trim($words), $this->me($request));

        return response()->json(['message' => $this->done('Answered', 'The pharmacist reads it when the page is opened again. If it is urgent, call too.')]);
    }

    /** @return ?array{id: string, words: ?string, names: list<string>, items: list<array<string, string>>} The patient has asked for this one */
    private function start(Request $request, ?string $ask): ?array
    {
        return $ask === null || ! Str::isUuid($ask) ? null : app(RepeatReport::class)->start(app(AskDesk::class)->open($ask, $this->patient($request)));
    }

    private function patient(Request $request): Patient
    {
        return Patient::query()->findOrFail($this->part($request, 'patient'));
    }

    private function script(Request $request): Prescription
    {
        $this->allow($request, Ability::SeeScripts);

        return Prescription::query()->with(['patient', 'person', 'given'])->findOrFail($this->part($request, 'script'));
    }

    /** By name: the address of the app has the centre in it too. */
    private function part(Request $request, string $name): string
    {
        $value = $request->route($name);

        return is_string($value) ? $value : abort(404);
    }
}
