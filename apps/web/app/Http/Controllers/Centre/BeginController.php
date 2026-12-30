<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Country\Country;
use App\OwnStart\Beginning;
use App\OwnStart\OwnStart;
use App\OwnStart\OwnStartPages;
use App\OwnStart\TryingGate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** A doctor who began alone: set-up before our check, the first day, and what comes after the free days. */
final class BeginController extends CentreController
{
    public function index(Request $request, OwnStartPages $pages): Response
    {
        $this->own($request);

        return Inertia::render('centre/Begin', [...$this->frame($request), 'page' => $pages->page($this->centre($request), $this->me($request))]);
    }

    public function numbers(Request $request, Beginning $begin): RedirectResponse
    {
        $this->own($request);
        $centre = $this->centre($request);
        abort_unless($centre->status === TryingGate::STATUS, 404);
        $country = Country::of($centre->country);
        $request->merge(['practice' => preg_replace('/\s/', '', $request->string('practice')->toString()), 'council' => $request->string('council')->squish()->upper()->toString()]);
        $said = $request->validate(['council' => ['required', 'string', 'min:4', 'max:30', 'regex:/^(?=.*\d)[A-Z0-9 .\/-]+$/'], 'practice' => ['required', "regex:/{$country->practiceNumber}/"], 'mine' => ['accepted']],
            ['council.*' => 'Type your number at the council, as it stands on your card.', 'practice.*' => $country->practiceNumberHint, 'mine.*' => 'These have to be your own numbers. A number of somebody else is a crime.']);
        $begin->numbers($centre, $said['council'], $said['practice'], $this->me($request));

        return to_route('centre.begin')->with('message', $this->done('We check your numbers now', 'A person of our team looks them up and calls you. Go on with your set-up, and practise.'));
    }

    public function yes(Request $request, Beginning $begin): RedirectResponse
    {
        $this->owner($request);
        $price = (int) $request->validate(['price' => ['required', 'integer', 'min:0'], 'read' => ['accepted']], ['price.*' => 'Load the page again.', 'read.*' => 'Read the price first, then tick the box.'])['price'];
        $from = $begin->goOn($this->centre($request), $price, $this->me($request));

        return to_route('centre.begin')->with('message', $this->done('You stay with us', "The first invoice is for {$from->format('F Y')}. Until then it costs nothing."));
    }

    public function no(Request $request, Beginning $begin): RedirectResponse
    {
        $this->owner($request);
        $words = $request->validate(['words' => ['nullable', 'string', 'max:300']], ['words.*' => 'Use at most 300 letters.'])['words'] ?? '';
        $begin->stop($this->centre($request), str($words)->squish()->toString(), $this->me($request));

        return to_route('centre.begin')->with('message', $this->done('You pay nothing', 'We call you about your files. Nothing is closed, and you can still change your mind.'));
    }

    private function own(Request $request): void
    {
        abort_unless(OwnStart::query()->whereKey($this->centre($request)->id)->exists(), 404);
    }

    private function owner(Request $request): void
    {
        $this->own($request);
        abort_unless($this->me($request)->isOwner(), 403);
    }
}
