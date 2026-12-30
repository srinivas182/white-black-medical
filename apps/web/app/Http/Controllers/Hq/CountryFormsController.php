<?php

declare(strict_types=1);

namespace App\Http\Controllers\Hq;

use App\Access\HqAbility;
use App\Country\Country;
use App\Country\CountryKit;
use App\LocalRules\FormBook;
use App\LocalRules\LocalRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Papers that a country asks for, and its first practice. */
final class CountryFormsController extends HqController
{
    public function index(Request $request, string $land, FormBook $book): Response
    {
        $this->open($request);

        return Inertia::render('hq/CountryForms', [...$this->frame($request), 'page' => $book->page($land, $this->me($request))]);
    }

    public function store(Request $request, string $land, FormBook $book, LocalRules $rules): RedirectResponse
    {
        $this->open($request);
        $said = $request->validate([
            'title' => ['required', 'string', 'min:3', 'max:100'], 'who' => ['required', Rule::in(array_keys($rules->who))], 'source' => ['required', 'string', 'min:3', 'max:300'], 'replaces' => ['nullable', 'uuid'],
            'fields' => ['required', 'array', "max:{$rules->number('mostFields')}"], 'fields.*.label' => ['required', 'string', 'min:2', 'max:200'], 'fields.*.kind' => ['required', Rule::in(array_keys($rules->kinds))], 'fields.*.must' => ['required', 'boolean'], 'fields.*.options' => ['nullable', 'string', 'max:600'],
        ], ['title.*' => 'Write the name of the paper.', 'who.*' => 'Say who may sign it.', 'source.*' => 'Write where it stands that this paper is needed: a law, a page or a letter.', 'fields.required' => 'Write at least one question.', 'fields.max' => 'These are too many questions.', 'fields.*.label.*' => 'Write what is asked.', 'fields.*.kind.*' => 'Choose the kind of answer.', 'fields.*.options.*' => 'At most 600 letters.']);
        $fields = [];

        foreach (array_values($said['fields']) as $n => $f) {
            $options = $f['kind'] === 'choice' ? array_values(array_unique(array_filter(array_map(trim(...), explode(',', (string) ($f['options'] ?? '')))))) : [];
            $f['kind'] === 'choice' && count($options) < 2 && throw ValidationException::withMessages(["fields.{$n}.options" => 'Write at least two answers, with a comma between them.']);
            $fields[] = ['label' => str($f['label'])->squish()->toString(), 'kind' => (string) $f['kind'], 'must' => (bool) $f['must'], 'options' => $options];
        }

        /** @var 'doctor'|'care' $who */
        $who = $said['who'];
        $book->write($land, ['title' => str($said['title'])->squish()->toString(), 'who' => $who, 'source' => trim($said['source']), 'fields' => $fields, 'replaces' => $said['replaces'] ?? null], $this->me($request));

        return $this->to($land, 'The paper is written', 'No centre sees it yet. Somebody who works there has to read it.');
    }

    public function check(Request $request, string $land, string $countryform, FormBook $book): RedirectResponse
    {
        $this->open($request);
        $said = $request->validate(['expert' => ['required', 'string', 'min:5', 'max:120'], 'is' => ['required', 'string', 'min:3', 'max:120'], 'on' => ['required', 'date_format:Y-m-d', 'after:2020-01-01', 'before_or_equal:'.Country::here()->today()->toDateString()]],
            ['expert.*' => 'Write the full name of the person who has read it.', 'is.*' => 'Write what this person does there, for example nurse in a clinic.', 'on.*' => 'Choose the day. It cannot be in the future.']);
        $book->check($land, $countryform, trim($said['expert']), trim($said['is']), $said['on'], $this->me($request));

        return $this->to($land, 'Centres can use it now', 'Signed papers of the version before stay as they are.');
    }

    public function off(Request $request, string $land, string $countryform, FormBook $book): RedirectResponse
    {
        $this->open($request);
        $book->off($land, $countryform, $this->me($request));

        return $this->to($land, 'The paper is not offered any more', 'Signed papers stay as they are.');
    }

    public function pilot(Request $request, string $land, FormBook $book): RedirectResponse
    {
        $this->open($request);
        $centre = $request->validate(['centre' => ['nullable', 'uuid']], ['centre.*' => 'Choose a practice.'])['centre'] ?? null;
        $book->pilot($land, $centre, $this->me($request));

        return $centre === null ? $this->to($land, 'No first practice now', 'Nothing was closed there.') : $this->to($land, 'The first practice is chosen', 'Say under Hospitals who of us cares for it.');
    }

    private function open(Request $request): void
    {
        $this->allow($request, HqAbility::KeepCountries);
        abort_unless(app(CountryKit::class)->on(), 404);
    }

    private function to(string $land, string $title, string $text): RedirectResponse
    {
        return to_route('hq.country.forms', $land)->with('message', $this->done($title, $text));
    }
}
