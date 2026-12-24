<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Messages\OwnTexts;
use App\Messages\Templates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Own words of a centre for messages to patients. */
final class TextsController extends CentreController
{
    public function index(Request $request, OwnTexts $texts): Response
    {
        $this->allow($request, Ability::SetLook);

        return Inertia::render('centre/Texts', [...$this->frame($request), ...$texts->page($this->centre($request))]);
    }

    public function update(Request $request, string $key, OwnTexts $texts, Templates $templates): RedirectResponse
    {
        $this->allow($request, Ability::SetLook);
        $this->mustBeOwn($key, $templates);
        $request->validate(['text' => ['required', 'string', 'max:300']], ['text.required' => 'Type the text first.', 'text.*' => 'The text is too long.']);
        $text = OwnTexts::clean($request->string('text')->toString());
        $problem = $texts->problem($key, $text, $this->centre($request));

        if ($problem !== null) {
            throw ValidationException::withMessages(['text' => $problem]);
        }

        $texts->save($key, $text, $this->me($request));

        return to_route('centre.texts')->with('message', $this->done('Your text is saved', 'New SMS messages use it. What was sent before stays as it was.'));
    }

    public function standard(Request $request, string $key, OwnTexts $texts, Templates $templates): RedirectResponse
    {
        $this->allow($request, Ability::SetLook);
        $this->mustBeOwn($key, $templates);
        $texts->standard($key, $this->me($request));

        return to_route('centre.texts')->with('message', $this->done('The standard text is back', 'New messages use it from now on.'));
    }

    /** The sign-in code and warnings about money are never in the hands of a centre. */
    private function mustBeOwn(string $key, Templates $templates): void
    {
        abort_unless(in_array($key, array_column($templates->own(), 'key'), true), 404);
    }
}
