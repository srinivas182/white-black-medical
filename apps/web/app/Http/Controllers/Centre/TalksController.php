<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Http\Controllers\PassesNotes;
use App\Http\Requests\TalkRequest;
use App\Patients\Patient;
use App\Talks\Talk;
use App\Talks\TalkDesk;
use App\Talks\TalkReport;
use App\Talks\TalkRules;
use App\Updates\Updates;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as Answer;

/** Ask another doctor. Website and care app, so parts are read by name. */
final class TalksController extends CentreController
{
    use PassesNotes {
        photo as private photoAnswer;
    }

    public function index(Request $request): Response
    {
        $this->open($request);

        return Inertia::render('centre/Talks', [...$this->frame($request), 'board' => $this->report()->board($this->centre($request), $this->me($request))]);
    }

    public function create(Request $request): Response
    {
        $this->open($request, Ability::WriteNotes);

        return Inertia::render('centre/TalkNew', [...$this->frame($request), 'form' => $this->report()->form($this->patient($request), $this->centre($request), $this->me($request))]);
    }

    public function store(TalkRequest $request): RedirectResponse
    {
        $talk = $this->asked($request);

        return to_route('centre.talk', $talk->id)->with('message', $talk->kind === 'team' ? $this->done('Your colleague is asked', $talk->urgent ? 'A message is on its way. Call too if it is really urgent.' : 'The question stands on the first page of your colleague.') : $this->done('The question is on its way', 'The doctor opens it with the link, the own registration number and a code.'));
    }

    public function show(Request $request): Response
    {
        return Inertia::render('centre/Talk', [...$this->frame($request), 'talk' => $this->file($request), 'team' => array_map(fn (array $m): array => ['id' => $m['id'], 'name' => $m['name']], app(TalkDesk::class)->team($this->me($request)))]);
    }

    public function say(Request $request): RedirectResponse
    {
        $this->write($request);

        return $this->back($request);
    }

    public function advise(Request $request): RedirectResponse
    {
        $this->sign($request);

        return $this->back($request, 'Signed', 'With your name and the time. Your colleague decides what to do with it.');
    }

    public function decline(Request $request): RedirectResponse
    {
        app(TalkDesk::class)->decline($this->talk($request), $this->me($request));

        return $this->back($request, 'You said that you cannot help', 'Your colleague can ask somebody else.');
    }

    public function invite(TalkRequest $request): RedirectResponse
    {
        $talk = $this->talk($request, Ability::WriteNotes);
        // The yes was for one doctor. Another one needs another yes.
        $talk->kind === 'named' && $request->validate(['agreed' => ['accepted']], ['agreed.*' => 'Ask the patient again, and tick it.']);
        app(TalkDesk::class)->invite($talk, $request->said()['person'], $request->outside(), $this->centre($request), $this->me($request));

        return $this->back($request, 'One more doctor is asked', 'Who answers first helps you.');
    }

    public function again(Request $request): RedirectResponse
    {
        app(TalkDesk::class)->again($this->talk($request, Ability::WriteNotes), $this->part($request, 'guest'), $this->centre($request), $this->me($request));

        return $this->back($request, 'A new link is on its way', 'The link before it does not work any more.');
    }

    public function stop(Request $request): RedirectResponse
    {
        app(TalkDesk::class)->stop($this->talk($request, Ability::WriteNotes), $this->part($request, 'guest'), $this->me($request));

        return $this->back($request, 'Stopped', 'This doctor cannot open it any more. What was read cannot be taken back.');
    }

    public function finish(Request $request): RedirectResponse
    {
        $this->ends($request);

        return $this->back($request, 'Finished', 'Question, advice and what you do stand in the story of the patient.');
    }

    public function photo(Request $request): Answer
    {
        return $this->photoAnswer($request, app(TalkDesk::class)->photo($this->talk($request), $this->part($request, 'line')));
    }

    // The care app

    public function boardInApp(Request $request): JsonResponse
    {
        $this->open($request);

        return response()->json(['board' => $this->report()->board($this->centre($request), $this->me($request))]);
    }

    public function formInApp(Request $request): JsonResponse
    {
        $this->open($request, Ability::WriteNotes);

        return response()->json(['form' => $this->report()->form($this->patient($request), $this->centre($request), $this->me($request))]);
    }

    public function storeInApp(TalkRequest $request): JsonResponse
    {
        return response()->json(['talk' => $this->asked($request)->id], 201);
    }

    public function showInApp(Request $request): JsonResponse
    {
        return response()->json(['talk' => $this->file($request)]);
    }

    public function sayInApp(Request $request): JsonResponse
    {
        $this->write($request);

        return $this->showInApp($request);
    }

    public function adviseInApp(Request $request): JsonResponse
    {
        $this->sign($request);

        return $this->showInApp($request);
    }

    public function declineInApp(Request $request): JsonResponse
    {
        app(TalkDesk::class)->decline($this->talk($request), $this->me($request));

        return $this->showInApp($request);
    }

    public function finishInApp(Request $request): JsonResponse
    {
        $this->ends($request);

        return $this->showInApp($request);
    }

    private function asked(TalkRequest $request): Talk
    {
        $this->open($request, Ability::WriteNotes);

        return app(TalkDesk::class)->ask($this->patient($request), $request->said(), $this->centre($request), $this->me($request));
    }

    /** @return array<string, mixed> */
    private function file(Request $request): array
    {
        $talk = $this->talk($request);
        app(ActivityLog::class)->centreOnce($this->me($request), 'talk.read', ['person' => $talk->patient->name()], $talk->patient_id);

        return $this->report()->file($talk, $this->centre($request), $this->me($request));
    }

    private function write(Request $request): void
    {
        $data = $request->validate(['words' => ['nullable', 'required_without:picture', 'string', 'max:2000'], 'picture' => ['nullable', 'file', 'max:12288'], 'sure' => ['boolean'], 'key' => ['required', 'uuid']], ['words.*' => 'Write something, at most 2000 letters.', 'picture.*' => 'Take the photo again, at most 12 MB.']);
        $file = $request->file('picture');
        app(TalkDesk::class)->say($this->talk($request, Ability::WriteNotes), trim($data['words'] ?? ''), $file instanceof UploadedFile ? (string) $file->get() : null, $request->boolean('sure'), $data['key'], $this->centre($request), $this->me($request));
    }

    private function sign(Request $request): void
    {
        $data = $request->validate(['words' => ['required', 'string', 'min:5', 'max:4000'], 'key' => ['required', 'uuid']], ['words.*' => 'Write your advice.']);
        app(TalkDesk::class)->advise($this->talk($request, Ability::WriteNotes), trim($data['words']), $data['key'], $this->me($request));
    }

    private function ends(Request $request): void
    {
        $data = $request->validate(['end' => ['required', Rule::in(app(TalkRules::class)->keys('ends'))], 'words' => ['nullable', 'string', 'max:1000']], ['end.*' => 'Say what you do now.', 'words.*' => 'Use at most 1000 letters.']);
        app(TalkDesk::class)->finish($this->talk($request, Ability::WriteNotes), $data['end'], trim($data['words'] ?? ''), $this->me($request));
    }

    private function open(Request $request, Ability $ability = Ability::ReadNotes): void
    {
        $this->allow($request, $ability);
        abort_unless(app(Updates::class)->has(TalkDesk::UPDATE, $this->centre($request)), 404);
    }

    private function talk(Request $request, Ability $ability = Ability::ReadNotes): Talk
    {
        $this->open($request, $ability);

        return Talk::query()->with(['patient', 'asker', 'guests.person'])->findOrFail($this->part($request, 'talk'));
    }

    private function patient(Request $request): Patient
    {
        return Patient::query()->findOrFail($this->part($request, 'patient'));
    }

    private function back(Request $request, ?string $title = null, string $text = ''): RedirectResponse
    {
        $to = to_route('centre.talk', $this->part($request, 'talk'));

        return $title === null ? $to : $to->with('message', $this->done($title, $text));
    }

    private function part(Request $request, string $name): string
    {
        $part = $request->route($name);

        return is_string($part) ? $part : abort(404);
    }

    private function report(): TalkReport
    {
        return app(TalkReport::class);
    }
}
