<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Repeats\AskDesk;
use App\Repeats\RepeatReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Patients who ask for the next prescription, and where their medicine is. Website and care app. */
final class RepeatsController extends CentreController
{
    public function index(Request $request): Response
    {
        $this->open($request);

        return Inertia::render('centre/Repeats', [...$this->frame($request), 'board' => app(RepeatReport::class)->board($this->centre($request), $this->me($request))]);
    }

    /** For the care app. */
    public function list(Request $request): JsonResponse
    {
        $this->open($request);

        return response()->json(['asks' => app(RepeatReport::class)->open($this->centre($request)), 'mayWrite' => $this->me($request)->may(Ability::Prescribe)])->header('Cache-Control', 'no-store, private');
    }

    /** No, or come first. A yes is a signed prescription, see ScriptsController. */
    public function answer(Request $request): RedirectResponse|JsonResponse
    {
        $this->open($request);
        $said = $request->validate(['to' => ['required', Rule::in(['no', 'come'])], 'words' => ['required', 'string', 'min:3', 'max:300']], ['to.*' => 'Choose your answer.', 'words.*' => 'Write why, in words that the patient understands.']);
        // Only who may write a prescription may refuse one. Everybody of the care team may ask to come.
        $said['to'] === 'no' && $this->allow($request, Ability::Prescribe);
        app(AskDesk::class)->answer($this->named($request, 'again'), $said['to'], str($said['words'])->squish()->toString(), $this->centre($request), $this->me($request));

        return $request->is('api/*') ? $this->list($request) : to_route('centre.repeats')->with('message', $this->done('Answered', 'The patient gets a message that there is an answer, without a word about medicine.'));
    }

    private function open(Request $request): void
    {
        $this->allow($request, Ability::SeeScripts);
        abort_unless(app(AskDesk::class)->on($this->centre($request)), 404);
    }
}
