<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\FirstWeeks\FirstWeeks;
use App\FirstWeeks\TrainingRules;
use App\Start\PracticeGate;
use App\Updates\Updates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Two short questions to everybody of the team. HQ gets a number, not a name. */
final class FirstWeeksController extends CentreController
{
    public function day(Request $request, FirstWeeks $weeks): RedirectResponse
    {
        $this->here($request);
        $mood = $request->validate(['mood' => ['required', Rule::in(array_keys(app(TrainingRules::class)->moods))]], ['mood.*' => 'Choose one of the three.'])['mood'];
        $weeks->say($this->centre($request), $this->me($request), $mood);

        return $mood === 'bad'
            ? redirect('/centre/help?page=/centre')->with('message', $this->done('Thank you for telling us', 'What went wrong? Write it here, and a person of our team reads it.'))
            : to_route('centre.home')->with('message', $this->done('Thank you', 'We ask again tomorrow.'));
    }

    public function rate(Request $request, string $training, FirstWeeks $weeks): RedirectResponse
    {
        $this->here($request);
        $answer = $request->validate(['answer' => ['required', Rule::in(array_keys(app(TrainingRules::class)->answers))]], ['answer.*' => 'Choose one of the three.'])['answer'];
        $weeks->rate($this->centre($request), $this->me($request), $training, $answer);

        return to_route('centre.home')->with('message', $this->done('Thank you', $answer === 'alone' ? 'Good to hear.' : 'We look at what to show again.'));
    }

    private function here(Request $request): void
    {
        abort_if(app(PracticeGate::class)->isHere() || ! app(Updates::class)->has(FirstWeeks::UPDATE, $this->centre($request)), 404);
    }
}
