<?php

declare(strict_types=1);

namespace App\Http\Controllers\Patient;

use App\Http\Controllers\Controller;
use App\Http\Controllers\HandlesHelp;
use App\Support\Asker;
use App\Support\PatientAsker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class HelpController extends Controller
{
    use HandlesHelp;

    public function index(Request $request): Response
    {
        return Inertia::render('MyHelp', [...$this->helpPage($request)]);
    }

    public function show(Request $request, string $help): Response
    {
        return Inertia::render('MyHelp', [...$this->helpPage($request, $help)]);
    }

    public function store(Request $request): RedirectResponse
    {
        $new = $this->askHelp($request);

        return to_route('me.help.show', $new->id)->with('message', $this->done("Your question {$new->number} is sent", 'A person reads it. You get a message when the answer is here.'));
    }

    public function reply(Request $request, string $help): RedirectResponse
    {
        $this->replyHelp($request, $help);

        return to_route('me.help.show', $help)->with('message', $this->done('Sent', 'You get a message when the answer is here.'));
    }

    public function finish(Request $request, string $help): RedirectResponse
    {
        $this->closeHelp($request, $help);

        return to_route('me.help.show', $help)->with('message', $this->done('Good to hear', 'Write again below if it comes back.'));
    }

    protected function asker(Request $request): Asker
    {
        return PatientAsker::of($this->account($request));
    }
}
