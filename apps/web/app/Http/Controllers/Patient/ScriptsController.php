<?php

declare(strict_types=1);

namespace App\Http\Controllers\Patient;

use App\Centres\Centre;
use App\Http\Controllers\Controller;
use App\Refusal;
use App\Repeats\AskDesk;
use App\Repeats\Parcel;
use App\Repeats\ParcelDesk;
use App\Scripts\MyScripts;
use App\Scripts\Prescription;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The prescriptions of the family with the code for the pharmacy. */
final class ScriptsController extends Controller
{
    public function index(Request $request, MyScripts $scripts): Response
    {
        return Inertia::render('me/Scripts', ['scripts' => $scripts->all($this->account($request))]);
    }

    /** The patient asks. A person at the centre answers, never the program. */
    public function ask(Request $request, MyScripts $scripts): RedirectResponse|JsonResponse
    {
        $said = $request->validate(['lines' => ['required', 'array', 'max:20'], 'lines.*' => ['integer', 'min:0', 'max:20'], 'changed' => ['required', 'boolean'], 'words' => ['nullable', 'required_if:changed,true,1', 'string', 'min:3', 'max:300'], 'key' => ['required', 'uuid']], ['lines.*' => 'Choose what you need.', 'changed.*' => 'Choose yes or no.', 'words.*' => 'Write what has changed.']);
        $words = $request->boolean('changed') ? str($said['words'] ?? '')->squish()->toString() : '';
        $scripts->with($this->account($request), $this->named($request, 'link'), $this->named($request, 'script'), fn (Prescription $script, Centre $centre) => app(AskDesk::class)->ask($script->id, array_values(array_map(intval(...), $said['lines'])), $words, $said['key'], $centre));

        return $this->back($request, $scripts, $this->done('Your centre has it', 'A person looks at it. You get a message when there is an answer.'));
    }

    public function off(Request $request, MyScripts $scripts): RedirectResponse|JsonResponse
    {
        $scripts->with($this->account($request), $this->named($request, 'link'), $this->named($request, 'script'), fn (Prescription $script) => app(AskDesk::class)->off($script->id));

        return $this->back($request, $scripts, $this->done('Taken back', 'Your centre does not answer this one.'));
    }

    /** Somebody else may take it. This is the yes in writing. */
    public function receiver(Request $request, MyScripts $scripts): RedirectResponse|JsonResponse
    {
        $name = str($request->validate(['name' => ['nullable', 'string', 'min:3', 'max:80']], ['name.*' => 'Type first name and surname.'])['name'] ?? '')->squish()->toString();
        $scripts->with($this->account($request), $this->named($request, 'link'), $this->named($request, 'script'), function (Prescription $script) use ($name): void {
            $parcel = Parcel::query()->where('prescription_id', $script->id)->whereIn('state', ['ready', 'sent'])->first() ?? throw new Refusal('Nothing is ready for you now.');
            app(ParcelDesk::class)->receiver($parcel->id, $name, 'The patient');
        });

        return $this->back($request, $scripts, $name === '' ? $this->done('Only you', 'Nobody else gets it.') : $this->done('Written down', 'Tell the code only to this person. The pharmacy sees the name.'));
    }

    /** @param  array{kind: string, title: string, text: string}  $said */
    private function back(Request $request, MyScripts $scripts, array $said): RedirectResponse|JsonResponse
    {
        return $request->is('api/*') ? $this->list($request, $scripts) : to_route('me.scripts')->with('message', $said);
    }

    public function list(Request $request, MyScripts $scripts): JsonResponse
    {
        return response()->json(['scripts' => $scripts->all($this->account($request))])->header('Cache-Control', 'no-store, private');
    }
}
