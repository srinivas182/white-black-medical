<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\NoteHelp\HelpReport;
use App\NoteHelp\HelpRules;
use App\NoteHelp\NoteHelper;
use App\NoteHelp\SecondSignature;
use App\Patients\Patient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Drafts written by a computer, and the second signature. For website and care app. */
final class NoteHelpController extends CentreController
{
    /** Kilobytes. Twenty minutes of speech are about 4 MB. */
    private const int BIGGEST = 12_288;

    public function index(Request $request): Response
    {
        $me = $this->me($request);
        abort_unless($me->may(Ability::WriteNotes) || $me->may(Ability::ManageConnections), 403);
        abort_unless($this->helper()->on($this->centre($request)), 404);

        return Inertia::render('centre/NoteHelp', [...$this->frame($request), ...$this->report()->numbers($me, $me->may(Ability::ManageConnections), $this->centre($request)), 'mayConnect' => $me->may(Ability::ManageConnections)]);
    }

    public function start(Request $request, HelpRules $rules): JsonResponse
    {
        $this->allow($request, Ability::WriteNotes);
        abort_unless($this->helper()->on($this->centre($request)), 404);
        $data = $request->validate([
            'way' => ['required', Rule::in(array_keys($rules->rules['ways']))], 'yes' => ['required', Rule::in(['patient', 'carer'])], 'key' => ['required', 'uuid'],
            'template' => ['nullable', Rule::in(array_keys($rules->templates))], 'seconds' => ['nullable', 'integer', 'min:0', 'max:'.($rules->rules['mostMinutes'] * 60 + 30)],
            'words' => ['nullable', 'required_if:way,typed', 'string', 'max:'.$rules->rules['mostLetters']],
            // Browsers call a sound without a picture a video too.
            'sound' => ['nullable', 'required_unless:way,typed', 'file', 'max:'.self::BIGGEST, 'mimetypes:audio/webm,video/webm,audio/ogg,video/ogg,application/ogg,audio/mp4,video/mp4,audio/x-m4a'],
        ], ['yes.*' => 'Ask the patient first, and tap who said yes.', 'words.*' => 'Type what happened, in short words.', 'sound.max' => 'This is too long. Speak in two parts.', 'sound.*' => 'There is no sound. Try again, or type.', 'seconds.*' => "At most {$rules->rules['mostMinutes']} minutes."]);
        $sound = $request->file('sound');
        $help = $this->helper()->start($this->patient($request), $data['way'], $sound instanceof UploadedFile && $data['way'] !== 'typed' ? (string) $sound->get() : null, $data['way'] === 'typed' ? trim((string) $data['words']) : null, (int) ($data['seconds'] ?? 0), $data['yes'], $data['template'] ?? null, $data['key'], $this->me($request));

        return $this->say(['help' => $this->report()->view($help->refresh())], 201);
    }

    public function show(Request $request): JsonResponse
    {
        $this->allow($request, Ability::WriteNotes);

        return $this->say(['help' => $this->report()->view($this->helper()->mine($this->part($request, 'help'), $this->patient($request), $this->me($request)))]);
    }

    public function take(Request $request): JsonResponse
    {
        $this->allow($request, Ability::WriteNotes);
        $lines = $request->validate(['lines' => ['present', 'array', 'max:200'], 'lines.*' => ['integer', 'min:0']])['lines'];

        return $this->say(['body' => (object) $this->helper()->take($this->helper()->mine($this->part($request, 'help'), $this->patient($request), $this->me($request)), array_values(array_map(intval(...), $lines)))]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $this->allow($request, Ability::WriteNotes);
        $this->helper()->throwAway($this->helper()->mine($this->part($request, 'help'), $this->patient($request), $this->me($request)));

        return $this->say(['ok' => true]);
    }

    public function answer(Request $request): RedirectResponse
    {
        $agreed = $this->answered($request);

        return to_route('story', $this->part($request, 'patient'))->with('message', $agreed ? $this->done('Signed by you too', 'Your name and the time stand next to the note.') : $this->done('Sent back', 'Your words stand on the first page of your colleague.'));
    }

    public function answerInApp(Request $request): JsonResponse
    {
        return $this->say(['agreed' => $this->answered($request)]);
    }

    private function answered(Request $request): bool
    {
        $this->allow($request, Ability::WriteNotes);
        $data = $request->validate(['agree' => ['required', 'boolean'], 'words' => ['nullable', 'required_if:agree,false,0', 'string', 'max:500']], ['words.*' => 'Say what has to change.']);
        app(SecondSignature::class)->answer($this->part($request, 'note'), (bool) $data['agree'], trim($data['words'] ?? ''), $this->patient($request), $this->me($request));

        return (bool) $data['agree'];
    }

    /** Fresh for each request: a controller can live longer than the open centre. */
    private function helper(): NoteHelper
    {
        return app(NoteHelper::class);
    }

    private function report(): HelpReport
    {
        return app(HelpReport::class);
    }

    private function patient(Request $request): Patient
    {
        return Patient::query()->findOrFail($this->part($request, 'patient'));
    }

    /** By name: the address of the app has the centre in it too. */
    private function part(Request $request, string $name): string
    {
        $value = $request->route($name);

        return is_string($value) ? $value : abort(404);
    }

    /** @param  array<string, mixed>  $data */
    private function say(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status)->header('Cache-Control', 'no-store, private');
    }
}
