<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\FirstWeeks\FirstWeeks;
use App\Fixes\FixReport;
use App\Http\Controllers\HandlesHelp;
use App\Support\Asker;
use App\Support\Films;
use App\Support\HelpReport;
use App\Support\SupportLook;
use App\Support\SupportLooks;
use App\Updates\Updates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

final class HelpController extends CentreController
{
    use HandlesHelp;

    public function index(Request $request): Response
    {
        return Inertia::render('centre/Help', [...$this->frame($request), 'looks' => $this->looks($request), 'repaired' => $this->repaired($request), 'films' => app(Films::class)->for($this->centre($request), $this->me($request)), ...$this->helpPage($request)]);
    }

    /** Pictures of our own pages with words, one after the other. */
    public function films(Request $request): Response
    {
        return Inertia::render('centre/Films', [...$this->frame($request), 'films' => app(Films::class)->for($this->centre($request), $this->me($request)), 'open' => $request->string('film')->limit(20, '')->toString()]);
    }

    public function show(Request $request, string $help): Response
    {
        return Inertia::render('centre/Help', [...$this->frame($request), 'looks' => $this->looks($request), 'repaired' => $this->repaired($request), 'films' => [], ...$this->helpPage($request, $help)]);
    }

    public function store(Request $request): RedirectResponse
    {
        $new = $this->askHelp($request);

        return to_route('centre.help.show', $new->id)->with('message', $this->done("Your question {$new->number} is sent", 'A person reads it. You get a message when the answer is here.'));
    }

    public function reply(Request $request, string $help): RedirectResponse
    {
        $this->replyHelp($request, $help);

        return to_route('centre.help.show', $help)->with('message', $this->done('Sent', 'You get a message when the answer is here.'));
    }

    public function finish(Request $request, string $help): RedirectResponse
    {
        $this->closeHelp($request, $help);

        return to_route('centre.help.show', $help)->with('message', $this->done('Good to hear', 'Write again below if it comes back.'));
    }

    /** Yes or no to HQ. The centre can open less than was asked. */
    public function answerLook(Request $request, string $look, SupportLooks $looks): RedirectResponse
    {
        $this->allow($request, Ability::LetHqIn);
        $data = $request->validate(['yes' => ['required', 'boolean'], 'areas' => ['array'], 'areas.*' => [Rule::in(array_keys(SupportLook::AREAS))]]);
        DB::transaction(fn () => $looks->answer($this->look($request, $look), (bool) $data['yes'], array_values($data['areas'] ?? []), $this->me($request)));

        return to_route('centre.help')->with('message', $data['yes'] ? $this->done('HQ can look now', 'Only at what you chose. You can stop it at any time.') : $this->done('You said no', 'HQ sees nothing of your centre.'));
    }

    public function stopLook(Request $request, string $look, SupportLooks $looks): RedirectResponse
    {
        $this->allow($request, Ability::LetHqIn);
        DB::transaction(fn () => $looks->stop($this->look($request, $look), $this->me($request)));

        return to_route('centre.help')->with('message', $this->done('It is stopped', 'HQ sees nothing of your centre any more.'));
    }

    /** @return list<array<string, mixed>> What HQ asked and saw, for the people who decide. */
    private function looks(Request $request): array
    {
        return $this->me($request)->may(Ability::LetHqIn) ? array_values(SupportLook::query()->where('for_centre_id', $this->centre($request)->id)->latest()->orderByDesc('id')->limit(10)->get()->map(app(HelpReport::class)->look(...))->all()) : [];
    }

    /** @return list<array<string, mixed>> */
    private function repaired(Request $request): array
    {
        return app(Updates::class)->has(FirstWeeks::UPDATE, $this->centre($request)) ? app(FixReport::class)->forCentre($this->centre($request)) : [];
    }

    private function look(Request $request, string $id): SupportLook
    {
        return SupportLook::query()->where('for_centre_id', $this->centre($request)->id)->findOrFail($id);
    }

    protected function asker(Request $request): Asker
    {
        $me = $this->me($request);

        return new Asker('centre', $this->account($request), $me->name, centreId: $this->centre($request)->id, all: $me->may(Ability::LetHqIn));
    }
}
