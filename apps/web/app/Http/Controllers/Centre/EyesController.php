<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Country\Country;
use App\Eyes\EyeBook;
use App\Eyes\EyeReport;
use App\Eyes\EyeRules;
use App\Eyes\EyeTest;
use App\Eyes\GlassesOrder;
use App\Eyes\GlassesScript;
use App\Look\Looks;
use App\Patients\Patient;
use App\Scripts\Prescriber;
use App\Scripts\ScriptDesk;
use App\Updates\Updates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Eyes: tests, prescriptions for glasses, and orders. Everybody who reads notes may look. Only an optometrist writes. */
final class EyesController extends CentreController
{
    private const array EYE = ['plain', 'sphere', 'cylinder', 'axis', 'add', 'best', 'half', 'height'];

    public function index(Request $request, EyeReport $report): Response
    {
        $this->open($request, true);

        return Inertia::render('centre/EyesBoard', [...$this->frame($request), 'board' => $report->board($this->centre($request))]);
    }

    public function show(Request $request, EyeReport $report): Response
    {
        $this->open($request, false);

        return Inertia::render('centre/Eyes', [...$this->frame($request), 'file' => $report->file($this->patient($request), $this->centre($request), $this->me($request)), 'doubts' => $request->session()->get('doubts', [])]);
    }

    public function register(Request $request, ScriptDesk $desk): RedirectResponse
    {
        $this->open($request, true);
        $said = $request->validate(['qualification' => ['required', 'string', 'max:80'], 'registration' => ['required', 'string', 'max:30']], ['qualification.*' => 'Type your qualification.', 'registration.*' => 'Type your number at the HPCSA.']);
        $old = Prescriber::of($this->me($request)->id)->details ?? ['practice' => '', 'credential' => ''];
        $desk->register(['qualification' => $said['qualification'], 'registration' => $said['registration'], 'practice' => $old['practice'], 'credential' => $old['credential']], $this->me($request));

        return back()->with('message', $this->done('Saved', 'It stands on each prescription that you sign.'));
    }

    public function test(Request $request, EyeBook $book): RedirectResponse
    {
        $this->open($request, true);
        $said = $request->validate(['key' => ['required', 'uuid'], 'day' => ['required', 'date_format:Y-m-d'], 'reason' => ['required', 'string', 'max:200'], 'words' => ['nullable', 'string', 'max:1000'], 'corrects' => ['nullable', 'uuid'], 'why' => ['required_with:corrects', 'nullable', 'string', 'min:3', 'max:200'], 'looked' => ['boolean'],
            'right' => ['required', 'array'], 'left' => ['required', 'array'], 'right.*' => ['nullable', 'string', 'max:30'], 'left.*' => ['nullable', 'string', 'max:30']], ['reason.*' => 'Write why the patient came.', 'why.*' => 'Say what was wrong.', 'day.*' => 'Choose the day.']);
        $eye = fn (array $e): array => array_map(fn (string $k): string => trim((string) ($e[$k] ?? '')), array_combine(self::EYE, self::EYE));
        $patient = $this->patient($request);
        /** @var array{plain: string, sphere: string, cylinder: string, axis: string, add: string, best: string, half: string, height: string} $right */
        $right = $eye($said['right']);
        /** @var array{plain: string, sphere: string, cylinder: string, axis: string, add: string, best: string, half: string, height: string} $left */
        $left = $eye($said['left']);
        $made = $book->test($patient, ['reason' => str($said['reason'])->squish()->toString(), 'right' => $right, 'left' => $left, 'words' => trim($said['words'] ?? '')], $said['day'], $said['corrects'] ?? null, str($said['why'] ?? '')->squish()->toString(), $request->boolean('looked'), $said['key'], $this->country($request), $this->me($request));

        return $made instanceof EyeTest
            ? to_route('centre.eyes.file', $patient->id)->with('message', $this->done('The test is saved', 'With your name and the time.'))
            : back()->with('doubts', $made)->with('message', ['kind' => 'stopped', 'title' => 'Look again', 'text' => 'Nothing is saved yet. Something could be a slip of the finger.']);
    }

    public function sign(Request $request, EyeBook $book, EyeRules $rules): RedirectResponse
    {
        $this->open($request, true);
        $said = $request->validate(['key' => ['required', 'uuid'], 'test' => ['required', 'uuid'], 'kind' => ['required', Rule::in(array_keys($rules->eyes['lenses']))], 'lens' => ['required', 'string', 'max:120'], 'extras' => ['nullable', 'string', 'max:200'], 'advice' => ['nullable', 'string', 'max:300'], 'months' => ['required', 'integer', Rule::in($rules->eyes['months'])], 'way' => ['required', Rule::in(['paper', 'service'])], 'pin' => ['nullable', 'required_if:way,service', 'string', 'max:20'], 'looked' => ['accepted'], 'in_app' => ['boolean']],
            ['kind.*' => 'Choose what the glasses are for.', 'lens.*' => 'Write the make and kind of the lens.', 'months.*' => 'Choose how long it is good.', 'looked.*' => 'Compare each number with your test, also + and −, then tick the box.', 'pin.*' => 'Type your PIN.']);
        $patient = $this->patient($request);
        $script = $book->sign($patient, $said['test'], ['kind' => $said['kind'], 'lens' => str($said['lens'])->squish()->toString(), 'extras' => str($said['extras'] ?? '')->squish()->toString(), 'advice' => str($said['advice'] ?? '')->squish()->toString(), 'months' => (int) $said['months'], 'way' => $said['way'], 'pin' => $said['pin'] ?? '', 'inApp' => $request->boolean('in_app'), 'key' => $said['key']], $this->centre($request), $this->me($request));

        return to_route('centre.eyes.paper', $script->id)->with('message', $script->signed === 'paper' ? $this->done('Print it and sign by hand', 'Without your signature it is not good.') : $this->done('It is signed', 'The patient finds it in the app.'));
    }

    public function paper(Request $request, EyeReport $report, Looks $looks): Response
    {
        $this->open($request, false);
        $script = $this->script($request);

        return Inertia::render('centre/GlassesPaper', ['script' => $report->script($script, $this->country($request)->today()->toDateString()), 'patient' => $script->patient_id, 'logo' => $looks->of($this->centre($request))->front()]);
    }

    public function stop(Request $request, EyeBook $book): RedirectResponse
    {
        $this->open($request, true);
        $script = $this->script($request);
        $book->stop($script, $this->why($request), $this->me($request));

        return to_route('centre.eyes.file', $script->patient_id)->with('message', $this->done('The prescription is stopped', 'Paper that is out there still looks good. Call the patient.'));
    }

    public function order(Request $request, EyeBook $book): RedirectResponse
    {
        $this->open($request, true);
        $said = $request->validate(['key' => ['required', 'uuid'], 'frame' => ['required', 'string', 'max:120'], 'from' => ['required', 'string', 'max:120'], 'due' => ['required', 'date_format:Y-m-d'], 'words' => ['nullable', 'string', 'max:200']], ['frame.*' => 'Write which frame.', 'from.*' => 'Write who makes them.', 'due.*' => 'Choose the day.']);
        $script = $this->script($request);
        $book->order($script, ['frame' => str($said['frame'])->squish()->toString(), 'from' => str($said['from'])->squish()->toString(), 'words' => str($said['words'] ?? '')->squish()->toString()], $said['due'], $said['key'], $this->country($request), $this->me($request));

        return to_route('centre.eyes.file', $script->patient_id)->with('message', $this->done('The order is written down', 'We do not send it. Tell the laboratory yourself.'));
    }

    public function move(Request $request, EyeBook $book): RedirectResponse
    {
        $this->open($request, true);
        $said = $request->validate(['to' => ['required', Rule::in(['ordered', 'here', 'ready', 'collected', 'cancelled'])], 'measured' => ['boolean'], 'words' => ['nullable', 'string', 'max:200'], 'due' => ['nullable', 'date_format:Y-m-d']]);
        $order = GlassesOrder::query()->findOrFail($this->named($request, 'order'));
        $told = $book->move($order, $said['to'], $request->boolean('measured'), str($said['words'] ?? '')->squish()->toString(), $said['due'] ?? '', $this->centre($request), $this->me($request));

        return back(fallback: route('centre.eyes.file', $order->patient_id))->with('message', $this->done(['here' => 'The glasses are here', 'ready' => 'Ready to collect', 'collected' => 'Collected', 'ordered' => 'Sent back', 'cancelled' => 'The order is cancelled'][$said['to']], match ($said['to']) {
            'here' => 'Now measure both lenses.', 'ready' => $told ? 'The patient gets a message.' : 'No message goes out. Please call the patient.', 'ordered' => 'It waits again, with the new day.', default => 'With your name and the time.',
        }));
    }

    private function why(Request $request): string
    {
        return str((string) $request->validate(['why' => ['required', 'string', 'min:3', 'max:200']], ['why.*' => 'Say why in a few words.'])['why'])->squish()->toString();
    }

    private function patient(Request $request): Patient
    {
        return Patient::query()->findOrFail($this->named($request, 'patient'));
    }

    private function script(Request $request): GlassesScript
    {
        return GlassesScript::query()->with('patient')->findOrFail($this->named($request, 'script'));
    }

    private function country(Request $request): Country
    {
        return Country::of($this->centre($request)->country);
    }

    private function open(Request $request, bool $writes): void
    {
        $this->allow($request, $writes ? Ability::TestEyes : Ability::ReadNotes);
        abort_unless(app(Updates::class)->has(EyeBook::UPDATE, $this->centre($request)), 404);
    }
}
