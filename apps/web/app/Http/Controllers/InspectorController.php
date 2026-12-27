<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Controllers\Centre\InspectionsController;
use App\Inspections\InspectorDoor;
use App\Scripts\ScriptCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** The page for one inspector. Nobody is signed in: link and code open what the centre has chosen. */
final class InspectorController extends Controller
{
    /** The link leaves the address at once, so it does not stay in a list of visited pages. */
    public function enter(Request $request, string $token): RedirectResponse
    {
        app(InspectorDoor::class)->enter($request, $token);

        return to_route('inspector');
    }

    public function show(Request $request): Response
    {
        return $this->quiet($request, 'Inspector', ['open' => app(InspectorDoor::class)->page($request)]);
    }

    public function open(Request $request): RedirectResponse
    {
        $said = $request->validate(['code' => ['required', 'string', 'max:30']], ['code.*' => 'Type the code that you got from the centre.']);
        app(InspectorDoor::class)->open($request, ScriptCode::plain($said['code']));

        return to_route('inspector');
    }

    public function sheet(Request $request, string $subject): Response
    {
        $sheet = app(InspectorDoor::class)->sheet($request, $subject);

        return $sheet === null ? to_route('inspector') : $this->quiet($request, 'InspectorSheet', ['sheet' => $sheet, 'back' => '/inspector', 'outside' => true]);
    }

    public function file(Request $request): Response
    {
        $file = app(InspectorDoor::class)->file($request, $this->named($request, 'dossier'));

        return $file === null ? to_route('inspector') : $this->quiet($request, 'InspectorFile', ['file' => $file]);
    }

    public function ask(Request $request): RedirectResponse
    {
        $said = $request->validate(['words' => ['required', 'string', 'min:3', 'max:500'], 'key' => ['required', 'uuid']], ['words.*' => 'Write what you need.']);
        app(InspectorDoor::class)->ask($request, trim($said['words']), $said['key']);

        return to_route('inspector')->with('message', $this->done('The centre has it', 'The answer stands here when you look again.'));
    }

    public function find(Request $request): RedirectResponse
    {
        $said = $request->validate(InspectionsController::finding(), InspectionsController::words());
        app(InspectorDoor::class)->find($request, ['subject' => $said['subject'], 'weight' => $said['weight'], 'words' => trim($said['words']), 'due' => $said['due'], 'key' => $said['key']]);

        return to_route('inspector')->with('message', $this->done('Written down', 'The centre sees it now. Your words cannot be changed.'));
    }

    public function judge(Request $request): RedirectResponse
    {
        $said = $request->validate(['fine' => ['required', 'boolean'], 'words' => ['nullable', 'required_if:fine,false', 'string', 'max:300']], ['words.*' => 'Write what is still missing.']);
        app(InspectorDoor::class)->judge($request, $this->named($request, 'defect'), $request->boolean('fine'), trim($said['words'] ?? ''));

        return to_route('inspector')->with('message', $this->done('Written down', $request->boolean('fine') ? 'This finding is closed.' : 'The centre goes on with it.'));
    }

    public function close(Request $request): RedirectResponse
    {
        $request->session()->forget(['inspector', 'inspector_at']);

        return to_route('inspector');
    }

    /** @param  array<string, mixed>  $data */
    private function quiet(Request $request, string $page, array $data): Response
    {
        $answer = Inertia::render($page, $data)->toResponse($request);
        $answer->headers->set('X-Robots-Tag', 'noindex');
        $answer->headers->set('Referrer-Policy', 'no-referrer');
        $answer->headers->set('Cache-Control', 'no-store, private');

        return $answer;
    }
}
