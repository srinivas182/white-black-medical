<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Connections\Catalogue;
use App\Connections\Connections;
use App\Country\Country;
use App\Imaging\ImageOrder;
use App\Imaging\ImageReading;
use App\Imaging\ImageRules;
use App\Imaging\PictureLetters;
use App\Imaging\ReadReport;
use App\NoteHelp\HelpReport;
use App\NoteHelp\HelpRules;
use App\NoteHelp\NoteHelp;
use App\NoteHelp\NoteHelper;
use App\Plain\PlainRules;
use App\Refusal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The radiologist: what waits, one picture beside an older one, and the report. */
final class ReadingController extends CentreController
{
    /** Kilobytes, as for a note. */
    private const int BIGGEST = 12_288;

    public function index(Request $request, ReadReport $report): Response
    {
        $this->here($request);
        abort_unless($report->mayRead($this->me($request)), 403);

        return Inertia::render('centre/ImagingReading', [...$this->frame($request), 'page' => $report->page($this->centre($request), $this->me($request))]);
    }

    public function show(Request $request, ReadReport $report): Response|RedirectResponse
    {
        $order = $this->toRead($request);

        // Not mine: then the page of the picture says who has it.
        if (! app(ImageReading::class)->isHeld($order) || $order->reader_id !== $this->me($request)->id) {
            return to_route('centre.imaging.order', $order->id);
        }

        app(ActivityLog::class)->centreOnce($this->me($request), 'imaging.read', ['person' => $order->patient->name()], $order->patient_id);

        return Inertia::render('centre/ImagingRead', [...$this->frame($request), 'desk' => $report->desk($order, $this->centre($request), $this->me($request)), 'doubts' => $request->session()->get('doubts', [])]);
    }

    public function take(Request $request, ImageReading $reading): RedirectResponse
    {
        $order = $this->toRead($request);
        $reading->take($order, $this->me($request));

        return to_route('centre.imaging.read', $order->id);
    }

    public function leave(Request $request, ImageReading $reading): RedirectResponse
    {
        $reading->leave($this->toRead($request), $this->me($request));

        return to_route('centre.imaging.reading')->with('message', $this->done('Put back', 'It is on the list for everybody again.'));
    }

    public function keep(Request $request, ImageReading $reading): RedirectResponse
    {
        $order = $this->toRead($request);
        $said = $request->validate(['seen' => ['nullable', 'string', 'max:6000'], 'conclusion' => ['nullable', 'string', 'max:2000'], 'limits' => ['nullable', 'string', 'max:500']]);
        $reading->keep($order, ['seen' => trim($said['seen'] ?? ''), 'conclusion' => trim($said['conclusion'] ?? ''), 'limits' => trim($said['limits'] ?? '')], $this->me($request));

        return back()->with('message', $this->done('Kept', 'Only you see it. It is not signed yet.'));
    }

    public function sign(Request $request, ImageReading $reading, ImageRules $rules): RedirectResponse
    {
        $order = $this->toRead($request);
        $said = $request->validate([
            'seen' => ['required', 'string', 'min:3', 'max:6000'], 'conclusion' => ['required', 'string', 'min:3', 'max:2000'], 'limits' => ['nullable', 'string', 'max:500'], 'compared' => ['nullable', 'array', 'max:'.$rules->report['mostCompared']], 'compared.*' => ['uuid', 'distinct'],
            'urgent' => ['required', 'boolean'], 'readOn' => ['required', Rule::in(array_keys($rules->report['readOn']))], 'registration' => ['required', 'string', 'regex:/'.Country::here()->offices['council']['pattern'].'/'], 'why' => ['nullable', 'string', 'max:300'], 'help' => ['nullable', 'uuid'], 'version' => ['required', 'integer', 'min:0'], 'sure' => ['boolean'],
        ], ['seen.*' => 'Write what you have seen.', 'conclusion.*' => 'Write the conclusion. The doctor reads this first.', 'urgent.*' => 'Can it wait, or not?', 'readOn.*' => 'Choose where you have read it.', 'registration.*' => 'Type your number at the '.Country::here()->offices['council']['name'].', for example '.Country::here()->offices['council']['example'].'.', 'compared.max' => 'Choose at most '.$rules->report['mostCompared'].'.']);
        $doubts = $reading->sign($order, [
            'seen' => trim($said['seen']), 'conclusion' => trim($said['conclusion']), 'limits' => trim($said['limits'] ?? ''), 'compared' => array_values($said['compared'] ?? []), 'urgent' => $request->boolean('urgent'), 'readOn' => $said['readOn'],
            'registration' => strtoupper($said['registration']), 'why' => $this->plain($said['why'] ?? ''), 'help' => $said['help'] ?? null, 'version' => (int) $said['version'], 'sure' => $request->boolean('sure'),
        ], $this->centre($request), $this->me($request));

        if ($doubts !== []) {
            return back()->with('doubts', $doubts)->with('message', ['kind' => 'stopped', 'title' => 'Look again', 'text' => 'Nothing is signed yet.']);
        }

        return to_route('centre.imaging.reading')->with('message', $this->done('Signed', $request->boolean('urgent') ? 'It goes to one doctor by name now, until somebody confirms it.' : 'The doctor who asked for it sees it now.'));
    }

    /** The doctor who looks after the patient. Works also when the switch was turned off: what cannot wait must have a way out. */
    public function seen(Request $request, ImageReading $reading): RedirectResponse|JsonResponse
    {
        abort_unless(ReadReport::mayConfirm($this->me($request)), 403);
        $said = $request->validate(['words' => ['nullable', 'string', 'max:300'], 'version' => ['required', 'integer']]);
        $reading->seen($this->one($request), $this->plain($said['words'] ?? ''), (int) $said['version'], $this->me($request));

        return $request->expectsJson() ? $this->say(['seen' => true]) : back()->with('message', $this->done('Written down', 'Your name and the time stand next to the report.'));
    }

    public function phoned(Request $request, ImageReading $reading): RedirectResponse
    {
        $order = $this->one($request);
        abort_unless(ImageReading::mayReport($this->me($request), $order->kind), 403);
        $said = $request->validate(['who' => ['required', 'string', 'min:3', 'max:80'], 'reached' => ['required', 'boolean'], 'version' => ['required', 'integer']], ['who.*' => 'Write the name of the doctor.', 'reached.*' => 'Did you reach the doctor?']);
        $reading->phoned($order, $this->plain($said['who']), $request->boolean('reached'), (int) $said['version'], $this->me($request));

        return back()->with('message', $request->boolean('reached') ? $this->done('Written down', 'Nobody is asked any more.') : $this->done('Written down', 'It still goes on to the next doctor.'));
    }

    public function elsewhere(Request $request, ImageReading $reading): RedirectResponse
    {
        $reading->elsewhere($this->toList($request), $this->plain($request->validate(['words' => ['required', 'string', 'min:3', 'max:200']], ['words.*' => 'Write who reads it.'])['words']), $this->me($request));

        return back()->with('message', $this->done('Off the list', 'The report comes from outside.'));
    }

    public function back(Request $request, ImageReading $reading): RedirectResponse
    {
        $reading->back($this->toList($request), $this->me($request));

        return back()->with('message', $this->done('On the list', 'The radiologist sees it now.'));
    }

    public function bring(Request $request, ImageReading $reading, ReadReport $report): RedirectResponse
    {
        $this->here($request);
        abort_unless($report->mayRead($this->me($request)), 403);
        $n = $reading->bring($this->me($request));

        return back()->with('message', $this->done("{$n} put on the list", 'Take off what already has a report from outside.'));
    }

    public function letter(Request $request, PictureLetters $letters, PlainRules $rules): RedirectResponse
    {
        $this->allow($request, Ability::ShowResults);
        $said = $request->validate([
            'head' => ['required', Rule::in(array_keys($rules->heads))], 'words' => ['required', 'string', 'min:3', 'max:2000'], 'next' => ['required', Rule::in(array_keys($rules->nexts))], 'nextOn' => ['nullable', 'date_format:Y-m-d'], 'lang' => ['required', Rule::in(array_keys($rules->langs))],
            'whole' => ['boolean'], 'told' => ['boolean'], 'tell' => ['boolean'], 'version' => ['required', 'integer'],
        ], ['head.*' => 'Choose how it looks.', 'words.*' => 'Write in simple words what it means and what to do.', 'next.*' => 'Choose what comes next.', 'nextOn.*' => 'Choose a day.']);
        $sent = $letters->show($this->one($request), [
            'head' => $said['head'], 'words' => trim($said['words']), 'next' => $said['next'], 'nextOn' => $said['nextOn'] ?? null, 'lang' => $said['lang'], 'whole' => $request->boolean('whole'), 'told' => $request->boolean('told'), 'tell' => $request->boolean('tell'), 'version' => (int) $said['version'],
        ], $this->centre($request), $this->me($request));

        return back()->with('message', $this->done('The patient sees it now', $sent ? 'A message is on its way. It says nothing about the picture.' : 'No message went out.'));
    }

    public function hide(Request $request, PictureLetters $letters): RedirectResponse
    {
        $this->allow($request, Ability::ShowResults);
        $letters->hide($this->one($request), $this->me($request));

        return back()->with('message', $this->done('Taken back', 'The patient does not see it any more.'));
    }

    /** Opens the licensed viewer of somebody else, in a window of its own. */
    public function viewer(Request $request, Connections $connections, Catalogue $catalogue): RedirectResponse
    {
        $order = $this->toRead($request);
        $on = $connections->proven('viewer') ?? throw new Refusal('No licensed viewer is connected.');
        app(ActivityLog::class)->centreOnce($this->me($request), 'imaging.viewer', ['person' => $order->patient->name()], $order->patient_id);

        return redirect()->away($catalogue->viewers($on->service)->address($on->keys, ['id' => $order->id, 'number' => $order->number]));
    }

    /** What the test viewer opens. Never on the live system. */
    public function practice(Request $request): Response
    {
        abort_unless(config()->boolean('platform.demo') && ! app()->isProduction(), 404);
        $order = $this->toRead($request);

        return Inertia::render('centre/ImagingPractice', [...$this->frame($request), 'number' => $order->number]);
    }

    public function speak(Request $request, HelpRules $rules, NoteHelper $helper): JsonResponse
    {
        $order = $this->held($request);
        abort_unless($helper->on($this->centre($request)), 404);
        $data = $request->validate([
            'way' => ['required', Rule::in(['speak', 'typed'])], 'key' => ['required', 'uuid'], 'seconds' => ['nullable', 'integer', 'min:0', 'max:'.($rules->rules['mostMinutes'] * 60 + 30)], 'words' => ['nullable', 'required_if:way,typed', 'string', 'max:'.$rules->rules['mostLetters']],
            'sound' => ['nullable', 'required_unless:way,typed', 'file', 'max:'.self::BIGGEST, 'mimetypes:audio/webm,video/webm,audio/ogg,video/ogg,application/ogg,audio/mp4,video/mp4,audio/x-m4a'],
        ], ['words.*' => 'Type what you see, in short words.', 'sound.max' => 'This is too long. Speak in two parts.', 'sound.*' => 'There is no sound. Try again, or type.']);
        $sound = $request->file('sound');
        $help = $helper->start($order->patient, $data['way'], $sound instanceof UploadedFile && $data['way'] !== 'typed' ? (string) $sound->get() : null, $data['way'] === 'typed' ? trim((string) $data['words']) : null, (int) ($data['seconds'] ?? 0), 'alone', null, $data['key'], $this->me($request), $order);

        return $this->say(['help' => app(HelpReport::class)->view($help->refresh())], 201);
    }

    public function draft(Request $request): JsonResponse
    {
        return $this->say(['help' => app(HelpReport::class)->view($this->help($request))]);
    }

    public function useDraft(Request $request, NoteHelper $helper): JsonResponse
    {
        $lines = $request->validate(['lines' => ['present', 'array', 'max:200'], 'lines.*' => ['integer', 'min:0']])['lines'];

        return $this->say(['body' => (object) $helper->take($this->help($request), array_values(array_map(intval(...), $lines)))]);
    }

    public function throwDraft(Request $request, NoteHelper $helper): JsonResponse
    {
        $helper->throwAway($this->help($request));

        return $this->say(['ok' => true]);
    }

    private function help(Request $request): NoteHelp
    {
        $order = $this->held($request);

        return NoteHelp::query()->where(['image_id' => $order->id, 'asked_by' => $this->me($request)->id])->findOrFail($this->named($request, 'draft'));
    }

    private function here(Request $request): void
    {
        abort_unless(app(ImageReading::class)->on($this->centre($request)), 404);
    }

    private function toRead(Request $request): ImageOrder
    {
        $this->here($request);
        $order = $this->one($request);
        abort_unless(ImageReading::mayReport($this->me($request), $order->kind), 403);

        return $order;
    }

    private function held(Request $request): ImageOrder
    {
        $order = $this->toRead($request);

        return app(ImageReading::class)->isHeld($order) && $order->reader_id === $this->me($request)->id ? $order : throw new Refusal('This one is not with you any more. Take it again from the list.');
    }

    private function toList(Request $request): ImageOrder
    {
        $this->here($request);
        $order = $this->one($request);
        abort_unless(ImageReading::mayReport($this->me($request), $order->kind) || $this->me($request)->may(Ability::SetUpImages), 403);

        return $order;
    }

    private function one(Request $request): ImageOrder
    {
        abort_unless($this->me($request)->may(Ability::SeeImages), 403);

        return ImageOrder::query()->with(['patient', 'exam', 'machine'])->findOrFail($this->named($request, 'image'));
    }

    private function plain(string $words): string
    {
        return str($words)->squish()->toString();
    }

    /** @param  array<string, mixed>  $data */
    private function say(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status)->header('Cache-Control', 'no-store, private');
    }
}
