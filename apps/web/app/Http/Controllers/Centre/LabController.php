<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Booking\BookingSettings;
use App\Care\CareBook;
use App\Collecting\CarryDesk;
use App\Collecting\CollectReport;
use App\Collecting\OutsideResults;
use App\Collecting\PickupDesk;
use App\Country\Country;
use App\Lab\BenchReport;
use App\Lab\LabBag;
use App\Lab\LabBench;
use App\Lab\LabBook;
use App\Lab\LabOrder;
use App\Lab\LabPlace;
use App\Lab\LabReport;
use App\Lab\LabRules;
use App\Lab\LabSample;
use App\Lab\LabSetup;
use App\Lab\LabTest;
use App\LabTrial\LabTrialReport;
use App\LocalLab\SameTests;
use App\Look\Looks;
use App\Messages\Messenger;
use App\Patients\Patient;
use App\Plain\PlainDesk;
use App\Plain\PlainReport;
use App\Refusal;
use App\Scripts\ScriptCode;
use App\Updates\Updates;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Tests and samples: order, label at the side of the patient, take, pack, and what the laboratory says. Website and care app. */
final class LabController extends CentreController
{
    public function index(Request $request, LabReport $report): Response|RedirectResponse
    {
        $this->here($request);

        // Whoever only keeps the list of tests has no business with names of patients.
        if (! $this->me($request)->may(Ability::SeeSamples)) {
            return to_route('centre.tests.setup');
        }

        return Inertia::render('centre/Tests', [...$this->frame($request), 'local' => app(SameTests::class)->on($this->centre($request)) && array_any([Ability::SetUpLab, Ability::TypeResults, Ability::KeepLab], fn (Ability $a): bool => $this->me($request)->may($a)), 'board' => $report->board($this->centre($request), $this->me($request)), 'plain' => $this->me($request)->may(Ability::ShowResults) && app(PlainDesk::class)->on($this->centre($request)) ? app(PlainReport::class)->waiting($this->me($request)) : null, 'outside' => app(PickupDesk::class)->on($this->centre($request)), 'elsewhere' => app(LabTrialReport::class)->elsewhere(), 'letters' => $this->readsResults($request) ? app(BenchReport::class)->letters($this->centre($request), $this->me($request)) : null]);
    }

    private function readsResults(Request $request): bool
    {
        return $this->me($request)->may(Ability::OrderTests);
    }

    public function list(Request $request, LabReport $report): JsonResponse
    {
        $this->open($request, Ability::SeeSamples);

        return $this->json(['board' => $report->board($this->centre($request), $this->me($request))]);
    }

    /** A scanner types the code and presses enter. */
    public function find(Request $request): RedirectResponse
    {
        $this->open($request, Ability::SeeSamples);
        $code = ScriptCode::plain($request->validate(['code' => ['required', 'string', 'max:40']], ['code.*' => 'Scan the tube, or type the code under the bars.'])['code']);
        $found = LabSample::query()->where('code', $code)->first();
        $old = $found === null ? LabSample::query()->whereJsonContains('old_codes', $code)->exists() : false;

        return $found !== null ? to_route('centre.tests.sample', $found->id) : throw ValidationException::withMessages(['code' => $old ? 'This is an old label. It does not count any more.' : 'No tube here has this code.']);
    }

    public function setup(Request $request, LabReport $report): Response
    {
        $this->open($request, Ability::SetUpLab);

        return Inertia::render('centre/TestsSetup', [...$this->frame($request), ...$report->list(true), 'results' => app(Updates::class)->has(LabBench::UPDATE, $this->centre($request)), 'outside' => app(OutsideResults::class)->on($this->centre($request)), 'local' => app(SameTests::class)->on($this->centre($request))]);
    }

    public function place(Request $request, LabSetup $setup): RedirectResponse
    {
        $this->open($request, Ability::SetUpLab);
        $said = $request->validate(['id' => ['nullable', 'uuid'], 'name' => ['required', 'string', 'min:2', 'max:80'], 'own' => ['required', 'boolean'], 'phone' => ['nullable', 'string', 'regex:/^[0-9 +()-]{9,30}$/'], 'active' => ['boolean']], ['name.*' => 'Type the name of the laboratory.', 'own.*' => 'Choose if it is yours.', 'phone.*' => 'This does not look like a phone number.']);
        $setup->place(isset($said['id']) ? LabPlace::query()->findOrFail((string) $said['id']) : null, str($said['name'])->squish()->toString(), $request->boolean('own'), trim($said['phone'] ?? ''), $request->boolean('active', true), $this->me($request));

        return back()->with('message', $this->done('Saved', 'Now add the tests from its handbook.'));
    }

    public function test(Request $request, LabSetup $setup, LabRules $rules): RedirectResponse
    {
        $this->open($request, Ability::SetUpLab);
        $said = $request->validate([
            'id' => ['nullable', 'uuid'], 'lab' => ['required', 'uuid'], 'name' => ['required', 'string', 'min:2', 'max:80'], 'tube' => ['required', Rule::in(array_keys($rules->tubes))], 'keep' => ['required', Rule::in(array_keys($rules->keeps))],
            'hours' => ['nullable', 'integer', 'min:1', 'max:720'], 'prepare' => ['nullable', 'string', 'max:200'], 'alone' => ['boolean'], 'active' => ['boolean'], 'careful' => ['boolean'], 'copied' => ['accepted'],
        ], ['lab.*' => 'Choose the laboratory.', 'name.*' => 'Type the name as it stands in the handbook.', 'tube.*' => 'Choose the tube.', 'keep.*' => 'Choose how it is kept.', 'hours.*' => 'Type whole hours from 1 to 720, or leave it empty.', 'copied.*' => 'Compare it with the handbook, then tick the box.']);
        $setup->test(isset($said['id']) ? LabTest::query()->findOrFail((string) $said['id']) : null, [
            'lab_id' => $said['lab'], 'name' => str($said['name'])->squish()->toString(), 'tube' => $said['tube'], 'keep' => $said['keep'], 'hours' => isset($said['hours']) ? (int) $said['hours'] : null,
            'prepare' => str($said['prepare'] ?? '')->squish()->toString(), 'alone' => $request->boolean('alone'), 'active' => $request->boolean('active', true), 'careful' => $request->boolean('careful'),
        ], $this->country($request), $this->me($request));

        return back()->with('message', $this->done('Saved', 'It counts for new orders. Old orders stay as they were.'));
    }

    public function patient(Request $request, LabReport $report): Response
    {
        $this->open($request, Ability::SeeSamples);
        // A collector works from the list of samples, and opens no files.
        $this->allow($request, Ability::ReadNotes);

        return Inertia::render('centre/TestsPatient', [...$this->frame($request), 'file' => $report->file($this->who($request), $this->centre($request), $this->me($request)), 'results' => $this->readsResults($request) ? app(BenchReport::class)->results(CareBook::files($this->who($request)), $this->country($request)) : [], 'doubts' => $request->session()->get('doubts', [])]);
    }

    /** From the page of tests, or from the note without leaving it. */
    public function order(Request $request, LabBook $book, LabRules $rules): RedirectResponse|JsonResponse
    {
        $this->open($request, Ability::OrderTests);
        $said = $request->validate([
            'key' => ['required', 'uuid'], 'tests' => ['required', 'array', 'min:1', "max:{$rules->mostTests}"], 'tests.*' => ['uuid'], 'reason' => ['required', 'string', 'min:3', 'max:300'], 'urgent' => ['boolean'], 'in_app' => ['boolean'],
            'by' => ['nullable', Rule::in(['patient', 'parent', 'carer'])], 'who' => ['nullable', 'string', 'max:80'], 'sure' => ['boolean'], 'talked' => ['boolean'],
        ], ['tests.*' => "Choose from 1 to {$rules->mostTests} tests.", 'reason.*' => 'Write why. The laboratory reads it.', 'by.*' => 'Choose who said yes.']);
        $patient = $this->who($request);
        $made = $book->order($patient, ['tests' => array_values($said['tests']), 'reason' => str($said['reason'])->squish()->toString(), 'urgent' => $request->boolean('urgent'), 'in_app' => $request->boolean('in_app'), 'by' => $said['by'] ?? '', 'who' => str($said['who'] ?? '')->squish()->toString(), 'sure' => $request->boolean('sure'), 'talked' => $request->boolean('talked'), 'key' => $said['key']], $this->centre($request), $this->me($request));

        if ($request->expectsJson()) {
            return response()->json($made instanceof LabOrder ? ['order' => ['number' => $made->number]] : ['doubts' => $made], $made instanceof LabOrder ? 201 : 200);
        }

        return $made instanceof LabOrder
            ? to_route('centre.tests.patient', $patient->id)->with('message', $this->done("Order {$made->number} is written down", 'It stands on the list of samples to take.'))
            : back()->with('doubts', $made)->with('message', ['kind' => 'stopped', 'title' => 'Look again', 'text' => 'Nothing is ordered yet. The same test was ordered a short time ago.']);
    }

    public function take(Request $request, LabReport $report): Response
    {
        $this->open($request, Ability::TakeSamples);

        return Inertia::render('centre/TestsTake', [...$this->frame($request), 'page' => $report->take($this->who($request), $this->country($request), $this->me($request))]);
    }

    public function takeInApp(Request $request, LabReport $report): JsonResponse
    {
        $this->open($request, Ability::TakeSamples);

        return $this->json(['page' => $report->take($this->who($request), $this->country($request), $this->me($request))]);
    }

    public function check(Request $request, LabBook $book): RedirectResponse
    {
        return $this->checked($request, $book)
            ? to_route('centre.tests.take', $this->named($request, 'patient'))->with('message', $this->done('It is the right person', 'Label the tubes here, at the side of the patient.'))
            : back()->with('message', ['kind' => 'stopped', 'title' => 'This is not the birth date in the file', 'text' => 'Take nothing. Ask again, or look at the ID. Is it another person, then open the right name.']);
    }

    public function checkInApp(Request $request, LabBook $book, LabReport $report): JsonResponse
    {
        $fits = $this->checked($request, $book);

        return $this->json(['fits' => $fits, 'page' => $report->take($this->who($request), $this->country($request), $this->me($request))]);
    }

    private function checked(Request $request, LabBook $book): bool
    {
        $this->open($request, Ability::TakeSamples);
        $said = $request->validate(['born' => ['required', 'date_format:Y-m-d'], 'name' => ['accepted'], 'samples' => ['required', 'array', 'min:1', 'max:40'], 'samples.*' => ['uuid'], 'way' => ['nullable', Rule::in(array_keys(app(LabRules::class)->ways))]], ['born.*' => 'Type the birth date that the patient says.', 'name.*' => 'Let the patient say the name, then tick the box.', 'samples.*' => 'Choose what you take now.', 'way.*' => 'Choose how you know who it is.']);
        $request->is('api/*') || isset($said['way']) || throw ValidationException::withMessages(['way' => 'Choose how you know who it is.']);

        return $book->check($this->who($request), $said['born'], array_values($said['samples']), $this->me($request), $said['way'] ?? '');
    }

    /** All open labels of this patient. One label for each page of the printer. */
    public function labels(Request $request, LabReport $report): Response|RedirectResponse
    {
        $this->open($request, Ability::TakeSamples);
        $page = $report->take($this->who($request), $this->country($request), $this->me($request));

        return $page['open'] === [] ? to_route('centre.tests.take', $this->named($request, 'patient')) : Inertia::render('centre/TestsLabels', ['page' => $page, 'only' => $request->string('only')->toString()]);
    }

    public function putBack(Request $request, LabBook $book): RedirectResponse
    {
        $this->open($request, Ability::TakeSamples);
        $book->putBack($this->who($request), $this->me($request));

        return to_route('centre.tests')->with('message', $this->done('Nothing was taken', 'Throw the labels away. They do not count any more.'));
    }

    public function relabel(Request $request, LabBook $book): RedirectResponse
    {
        $this->open($request, Ability::TakeSamples);
        $sample = $book->relabel($this->tube($request), $this->me($request));

        return to_route('centre.tests.labels', ['patient' => $sample->patient->merged_into ?? $sample->patient_id, 'only' => $sample->id])->with('message', $this->done('A new label', 'Throw the old one away. It does not count any more.'));
    }

    public function taken(Request $request, LabBook $book): RedirectResponse
    {
        $this->took($request, $book);

        return back()->with('message', $this->done('Taken', 'The label belongs to this tube and this patient.'));
    }

    public function takenInApp(Request $request, LabBook $book, LabReport $report): JsonResponse
    {
        $sample = $this->took($request, $book);
        $patient = Patient::query()->findOrFail($sample->patient->merged_into ?? $sample->patient_id);

        return $this->json(['page' => $report->take($patient, $this->country($request), $this->me($request))]);
    }

    private function took(Request $request, LabBook $book): LabSample
    {
        $this->open($request, Ability::TakeSamples);
        $said = $request->validate(['code' => ['required', 'string', 'max:40'], 'sticker' => ['boolean']], ['code.*' => 'Scan the label on the tube, or type the last four signs.']);

        return $book->take($this->tube($request), $said['code'], $request->boolean('sticker'), $this->me($request));
    }

    public function sample(Request $request, LabReport $report): Response
    {
        $this->open($request, Ability::SeeSamples);
        $sample = LabSample::query()->with(['lab', 'order'])->findOrFail($this->named($request, 'sample'));

        return Inertia::render('centre/TestsSample', [...$this->frame($request), 'page' => $report->sample($sample, $this->centre($request), $this->me($request))]);
    }

    /** For the own laboratory, or because the outside one said it on the phone. */
    public function answer(Request $request, LabBook $book, LabRules $rules): RedirectResponse
    {
        $this->here($request);
        $sample = $this->tube($request);
        $this->mayAnswer($request, $sample->lab);
        $said = $request->validate(['to' => ['required', Rule::in(['here', 'refused', 'lost'])], 'refusal' => ['nullable', 'required_if:to,refused', Rule::in(array_keys($rules->refusals))], 'words' => ['nullable', 'string', 'max:200']], ['refusal.*' => 'Choose why.', 'words.*' => 'Use at most 200 letters.']);
        $words = str($said['words'] ?? '')->squish()->toString();
        ! $sample->lab->own && mb_strlen($words) < 3 && throw ValidationException::withMessages(['words' => 'Write who at the laboratory told you.']);
        $book->answer($sample, $said['to'], $said['refusal'] ?? '', $words, $this->me($request)->name);

        return back()->with('message', $this->done(['here' => 'Received', 'refused' => 'Refused', 'lost' => 'Written down as not found'][$said['to']], $said['to'] === 'here' ? 'With your name and the time.' : 'Now decide: take it again, or not.'));
    }

    public function again(Request $request, LabBook $book, Messenger $messenger, Looks $looks): RedirectResponse
    {
        $this->open($request, Ability::TakeSamples);
        $new = $book->takeAgain($this->tube($request), $this->me($request));
        $phone = (string) BookingSettings::current()->phone;

        // The words do not say that it is about a sample.
        if ($request->boolean('message')) {
            $phone === '' && throw new Refusal('Your centre has no phone number yet. The owner writes it under Online booking. Call the patient yourself now.');
            $messenger->toPatient('come_again', ['centre' => $looks->of($this->centre($request))->messageName(), 'number' => $phone], $new->patient()->withoutGlobalScope('real')->firstOrFail());

            return to_route('centre.tests.sample', $new->id)->with('message', $this->done('On the list again, and a message is sent', 'It asks the patient to call you. It does not say why.'));
        }

        return to_route('centre.tests.sample', $new->id)->with('message', $this->done('It is on the list again', 'Call the patient. No message was sent.'));
    }

    public function off(Request $request, LabBook $book): RedirectResponse
    {
        $this->open($request, Ability::OrderTests);
        $why = str((string) $request->validate(['why' => ['required', 'string', 'min:3', 'max:200']], ['why.*' => 'Say why in a few words.'])['why'])->squish()->toString();
        $book->notNeeded($this->tube($request), $why, $this->me($request));

        return back()->with('message', $this->done('Written down', 'Nobody has to take it any more.'));
    }

    public function pack(Request $request, LabBook $book): RedirectResponse
    {
        $bag = $this->packed($request, $book);

        return to_route('centre.tests.bag', $bag->id)->with('message', $this->done('The bag is on its way', 'Print the paper and put it in the outer pocket.'));
    }

    public function packInApp(Request $request, LabBook $book, LabReport $report): JsonResponse
    {
        $bag = $this->packed($request, $book);

        return $this->json(['code' => $bag->lab->own ? '' : $bag->code, 'carry' => (string) $bag->refresh()->carry, 'board' => $report->board($this->centre($request), $this->me($request))]);
    }

    /** The clock of a phone can stand on another time zone. So the app says in how many hours, and the website a time of the centre. */
    private function packed(Request $request, LabBook $book): LabBag
    {
        $this->open($request, Ability::TakeSamples);
        // An app of before does not ask how warm it is, and says nothing about it.
        $asks = app(PickupDesk::class)->on($this->centre($request)) && (! $request->is('api/*') || $request->hasAny(['degrees', 'no_temp']));
        $said = $request->validate(['key' => ['required', 'uuid'], 'samples' => ['required', 'array', 'min:1', 'max:200'], 'samples.*' => ['uuid'], 'carrier' => ['required', 'string', 'min:2', 'max:80'], 'expected' => ['required_without:hours', 'date_format:Y-m-d H:i'], 'hours' => ['integer', 'between:1,72'], ...($asks ? array_diff_key(CollectController::warmth(), ['key' => 0]) : [])], [...CollectController::warmthWords(), 'samples.*' => 'Choose at least one tube.', 'carrier.*' => 'Write who takes it along.', 'expected.*' => 'Choose when it should be there.']);

        $bag = $book->pack(array_values($said['samples']), str($said['carrier'])->squish()->toString(), isset($said['hours']) ? now()->addHours((int) $said['hours']) : Carbon::parse($said['expected'], $this->country($request)->timezone)->utc(), $said['key'], $this->me($request));
        app(CarryDesk::class)->packed($bag, CollectController::degrees($said), $said['no_temp'] ?? null, $this->centre($request), $this->me($request));

        return $bag;
    }

    public function bag(Request $request, LabReport $report): Response
    {
        $this->open($request, Ability::SeeSamples);
        $bag = $this->sack($request);

        return Inertia::render('centre/TestsBag', [...$this->frame($request), 'bag' => $report->bag($bag, $this->country($request)), 'may' => $this->answers($request, $bag->lab), 'way' => app(CollectReport::class)->bag($bag, $this->centre($request))]);
    }

    public function paper(Request $request, LabReport $report): Response
    {
        $this->open($request, Ability::SeeSamples);
        $bag = $this->sack($request);
        $picture = $bag->lab->own ? '' : (new Writer(new ImageRenderer(new RendererStyle(220, 1), new SvgImageBackEnd)))->writeString(route('lab.scan', $bag->code));

        return Inertia::render('centre/TestsBagPaper', ['paper' => $report->paper($bag, $this->centre($request)), 'picture' => $picture, 'address' => $bag->lab->own ? '' : route('lab')]);
    }

    public function allHere(Request $request, LabBook $book): RedirectResponse
    {
        $this->here($request);
        $bag = $this->sack($request);
        $this->mayAnswer($request, $bag->lab);
        $said = $request->validate(['counted' => ['required', 'integer', 'min:1', 'max:999'], 'words' => [Rule::requiredIf(! $bag->lab->own), 'nullable', 'string', 'min:3', 'max:80']], ['counted.*' => 'Count the tubes, and type how many.', 'words.*' => 'Write who at the laboratory told you.']);
        $n = $book->allHere($bag, (int) $said['counted'], $this->me($request)->name.($bag->lab->own ? '' : ', told by '.str($said['words'])->squish()));

        return back()->with('message', $this->done("{$n} received", 'With your name and the time.'));
    }

    private function answers(Request $request, LabPlace $lab): bool
    {
        $me = $this->me($request);

        return $me->may(Ability::ReceiveSamples) || (! $lab->own && $me->may(Ability::TakeSamples));
    }

    private function mayAnswer(Request $request, LabPlace $lab): void
    {
        abort_unless($this->answers($request, $lab), 403);
    }

    private function who(Request $request): Patient
    {
        return Patient::query()->findOrFail($this->named($request, 'patient'));
    }

    private function tube(Request $request): LabSample
    {
        return LabSample::query()->with(['lab', 'patient' => fn ($q) => $q->withoutGlobalScope('real')])->findOrFail($this->named($request, 'sample'));
    }

    private function sack(Request $request): LabBag
    {
        return LabBag::query()->with('lab')->findOrFail($this->named($request, 'bag'));
    }

    private function country(Request $request): Country
    {
        return Country::of($this->centre($request)->country);
    }

    /** @param  array<string, mixed>  $data */
    private function json(array $data): JsonResponse
    {
        return response()->json($data)->header('Cache-Control', 'no-store, private');
    }

    private function open(Request $request, Ability $ability): void
    {
        $this->allow($request, $ability);
        $this->here($request);
    }

    private function here(Request $request): void
    {
        abort_unless($this->me($request)->may(Ability::SeeSamples) || $this->me($request)->may(Ability::SetUpLab), 403);
        abort_unless(app(Updates::class)->has(LabBook::UPDATE, $this->centre($request)), 404);
    }
}
