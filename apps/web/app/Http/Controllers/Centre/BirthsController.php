<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Births\Birth;
use App\Births\BirthBook;
use App\Births\BirthReport;
use App\Country\Country;
use App\Patients\Patient;
use App\Specialists\PeopleCareRules;
use App\Specialists\SpecialistBook;
use App\Updates\Updates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Mothers and babies. Everybody who reads notes may look. Midwife, nurse and doctor write. */
final class BirthsController extends CentreController
{
    public function index(Request $request): Response
    {
        $this->open($request, false);

        return Inertia::render('centre/BirthsBoard', [...$this->frame($request), 'board' => app(BirthReport::class)->board($this->centre($request))]);
    }

    public function create(Request $request): Response
    {
        $this->open($request, true);

        return Inertia::render('centre/BirthNew', [...$this->frame($request), 'patient' => app(SpecialistBook::class)->who($this->patient($request)), 'today' => $this->country($request)->today()->toDateString()]);
    }

    public function store(Request $request, PeopleCareRules $rules): RedirectResponse
    {
        $this->open($request, true);
        $number = fn (int $from, int $to): array => ['nullable', 'integer', "between:{$from},{$to}"];
        $said = $request->validate([
            'key' => ['required', 'uuid'], 'day' => ['required', 'date_format:Y-m-d'], 'time' => ['required', 'date_format:H:i'], 'place' => ['required', Rule::in(array_keys($rules->births['places']))], 'way' => ['required', Rule::in(array_keys($rules->births['ways']))], 'weeks' => ['required', 'integer', 'between:20,44'], 'loss' => $number(0, 6000), 'words' => ['nullable', 'string', 'max:3000'],
            'babies' => ['required', 'array', 'min:1', 'max:4'], 'babies.*.name' => ['nullable', 'string', 'max:60'], 'babies.*.sex' => ['required', Rule::in(['female', 'male', 'other'])], 'babies.*.died' => ['required', 'boolean'],
            'babies.*.weight' => $number(200, 7000), 'babies.*.length' => $number(15, 70), 'babies.*.head' => $number(10, 50), 'babies.*.apgar' => ['array', 'size:3'], 'babies.*.apgar.*' => $number(0, 10), 'babies.*.words' => ['nullable', 'string', 'max:1000'],
        ], [
            'day.*' => 'Choose the day of the birth.', 'time.*' => 'Write the time, like 14:30.', 'place.*' => 'Choose where.', 'way.*' => 'Choose how.', 'weeks.*' => 'Write the weeks of the pregnancy, 20 to 44.', 'loss.*' => 'Write millilitres, up to 6000.', 'babies.*.sex.*' => 'Choose what it is.',
            'babies.*.weight.*' => 'Write grams, like 3200.', 'babies.*.length.*' => 'Write whole centimetres.', 'babies.*.head.*' => 'Write whole centimetres.', 'babies.*.apgar.*.*' => 'Each number is 0 to 10.',
        ]);
        $int = fn (mixed $v): ?int => $v === null || $v === '' ? null : (int) $v;
        $babies = array_values(array_map(fn (array $b): array => [
            'name' => str($b['name'] ?? '')->squish()->toString(), 'sex' => $b['sex'], 'weight' => $int($b['weight'] ?? null), 'length' => $int($b['length'] ?? null), 'head' => $int($b['head'] ?? null),
            'apgar' => array_values(array_map($int, $b['apgar'] ?? [null, null, null])), 'died' => (bool) $b['died'], 'words' => trim($b['words'] ?? ''),
        ], $said['babies']));
        $about = ['time' => $said['time'], 'place' => $said['place'], 'way' => $said['way'], 'weeks' => (int) $said['weeks'], 'loss' => $int($said['loss'] ?? null), 'words' => trim($said['words'] ?? '')];
        $birth = app(BirthBook::class)->birth($this->patient($request), $said['day'], $about, $babies === [] ? abort(422) : $babies, $said['key'], $this->country($request), $this->me($request));
        $died = in_array(true, array_column($babies, 'died'), true);

        // No cheer when a baby has died.
        return to_route('centre.birth', $birth->id)->with('message', $died ? $this->done('It is written down', 'Below is what can help the parents now.') : $this->done('The birth is written down', 'Mother and baby have files that belong together.'));
    }

    public function show(Request $request): Response
    {
        $this->open($request, false);

        return Inertia::render('centre/Birth', [...$this->frame($request), 'file' => app(BirthReport::class)->file($this->birth($request), $this->centre($request), $this->me($request)), 'today' => $this->country($request)->today()->toDateString(), 'emergency' => $this->country($request)->emergency]);
    }

    public function check(Request $request, PeopleCareRules $rules): RedirectResponse
    {
        $this->open($request, true);
        $baby = $request->input('who') !== 'mother';
        $said = $request->validate([
            'key' => ['required', 'uuid'], 'who' => ['required', 'string', $baby ? 'uuid' : 'in:mother'], 'moment' => ['required', Rule::in(array_column($rules->births['moments'], 'key'))], 'day' => ['required', 'date_format:Y-m-d'],
            'items' => ['required', 'array:'.implode(',', array_keys($rules->births[$baby ? 'baby' : 'mother']['items']))], 'items.*' => [Rule::in(['fine', 'not', 'skip'])], 'signs' => ['array'], 'signs.*' => [Rule::in(array_keys($rules->signs($baby)))], 'words' => ['nullable', 'string', 'max:2000'],
        ], ['who.*' => 'Choose mother or baby.', 'moment.*' => 'Choose which look this is.', 'day.*' => 'Choose the day.', 'items.*' => 'Say something to each line. Not looked at is an answer too.']);
        $birth = $this->birth($request);
        $danger = app(BirthBook::class)->check($birth, $baby ? $said['who'] : null, $said['moment'], $said['day'], ['items' => $said['items'], 'signs' => array_values(array_unique($said['signs'] ?? [])), 'words' => trim($said['words'] ?? '')], $said['key'], $this->country($request), $this->me($request));

        return to_route('centre.birth', $birth->id)->with('message', $danger ? ['kind' => 'stopped', 'title' => 'Written down. Now act', 'text' => 'The page says what to do. It stays open until somebody answers it.'] : $this->done('Written down', 'With your name and the time.'));
    }

    public function takeBack(Request $request): RedirectResponse
    {
        $this->open($request, true);
        $birth = $this->birth($request);
        app(BirthBook::class)->takeBack($birth, $this->named($request, 'check'), $this->words($request, 'why'), $this->me($request));

        return to_route('centre.birth', $birth->id)->with('message', $this->done('Taken back', 'The old line stays, crossed out.'));
    }

    public function answered(Request $request): RedirectResponse
    {
        $this->open($request, true);
        $birth = $this->birth($request);
        app(BirthBook::class)->answered($birth, $this->words($request, 'words'), $this->me($request));

        return to_route('centre.birth', $birth->id)->with('message', $this->done('Written down', 'It is off the list.'));
    }

    public function died(Request $request): RedirectResponse
    {
        $this->open($request, true);
        $birth = $this->birth($request);
        $said = $request->validate(['baby' => ['required', 'uuid'], 'day' => ['required', 'date_format:Y-m-d'], 'sure' => ['accepted']], ['day.*' => 'Choose the day.', 'sure.*' => 'Look at the name once more, then tick the box.']);
        app(BirthBook::class)->died($birth, $said['baby'], $said['day'], $this->country($request), $this->me($request));

        return to_route('centre.birth', $birth->id)->with('message', $this->done('It is written down', 'No check comes up for the baby any more, and no message goes out for this file.'));
    }

    private function words(Request $request, string $name): string
    {
        return str((string) $request->validate([$name => ['required', 'string', 'min:3', 'max:300']], ["{$name}.*" => 'Write a few words.'])[$name])->squish()->toString();
    }

    private function birth(Request $request): Birth
    {
        return Birth::query()->findOrFail($this->named($request, 'birth'));
    }

    private function patient(Request $request): Patient
    {
        return Patient::query()->findOrFail($this->named($request, 'patient'));
    }

    private function country(Request $request): Country
    {
        return Country::of($this->centre($request)->country);
    }

    private function open(Request $request, bool $writes): void
    {
        $this->allow($request, $writes ? Ability::CareForBirths : Ability::ReadNotes);
        abort_unless(app(Updates::class)->has(BirthBook::UPDATE, $this->centre($request)), 404);
    }
}
