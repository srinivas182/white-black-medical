<?php

declare(strict_types=1);

namespace App\Http\Controllers\Hq;

use App\Access\HqAbility;
use App\Centres\Centre;
use App\FirstWeeks\Training;
use App\FirstWeeks\TrainingDesk;
use App\FirstWeeks\TrainingReport;
use App\FirstWeeks\TrainingRules;
use App\Identity\HqMember;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Trainings of new centres, and how their first weeks go. */
final class TrainingController extends HqController
{
    public function index(Request $request, TrainingReport $report): Response
    {
        $this->allow($request, HqAbility::OpenCentres);

        return Inertia::render('hq/Training', [...$this->frame($request), 'page' => $report->page()]);
    }

    public function show(Request $request, string $training, TrainingReport $report): Response
    {
        $this->allow($request, HqAbility::OpenCentres);

        return Inertia::render('hq/TrainingSheet', [...$this->frame($request), 'training' => $report->line(Training::query()->with('centre')->findOrFail($training))]);
    }

    public function store(Request $request, TrainingDesk $desk): RedirectResponse
    {
        $this->allow($request, HqAbility::OpenCentres);
        $data = $request->validate([
            'centre' => ['required', 'uuid'], 'trainer' => ['required', 'uuid'], 'kind' => ['required', Rule::in(array_keys(app(TrainingRules::class)->kinds))], 'day' => ['required', 'date_format:Y-m-d'], 'time' => ['required', 'date_format:H:i'],
            'minutes' => ['required', 'integer', 'min:15', 'max:'.app(TrainingRules::class)->longest], 'topics' => ['required', 'array', 'min:1'], 'topics.*' => ['distinct', Rule::in(array_keys(app(TrainingRules::class)->titles()))], 'key' => ['required', 'uuid'],
        ], ['centre.*' => 'Choose a centre.', 'trainer.*' => 'Choose who goes there.', 'day.*' => 'Choose a day.', 'time.*' => 'Choose a time.', 'minutes.*' => 'Between 15 minutes and 8 hours.', 'topics*' => 'Choose at least one topic.']);
        $centre = Centre::query()->where('status', 'active')->whereKey($data['centre'])->firstOrFail();
        $trainer = HqMember::query()->whereKey($data['trainer'])->firstOrFail();
        $trainer->may(HqAbility::OpenCentres) || throw ValidationException::withMessages(['trainer' => 'This person does not train centres.']);
        $desk->plan($centre, $trainer, $data['kind'], $data['day'], $data['time'], (int) $data['minutes'], array_values($data['topics']), $data['key'], $this->me($request));

        return to_route('hq.training')->with('message', $this->done('The training is planned', "{$centre->name} gets a message, and sees it on My day."));
    }

    public function move(Request $request, string $training, TrainingDesk $desk): RedirectResponse
    {
        $this->allow($request, HqAbility::OpenCentres);
        $data = $request->validate(['day' => ['required', 'date_format:Y-m-d'], 'time' => ['required', 'date_format:H:i']], ['day.*' => 'Choose a day.', 'time.*' => 'Choose a time.']);
        $desk->move(Training::query()->findOrFail($training), $data['day'], $data['time'], $this->me($request));

        return to_route('hq.training.show', $training)->with('message', $this->done('Moved', 'The centre gets a message with the new time.'));
    }

    public function off(Request $request, string $training, TrainingDesk $desk): RedirectResponse
    {
        $this->allow($request, HqAbility::OpenCentres);
        $why = trim($request->validate(['why' => ['required', 'string', 'min:3', 'max:300']], ['why.*' => 'Say why in a few words.'])['why']);
        $desk->callOff(Training::query()->findOrFail($training), $why, $this->me($request));

        return to_route('hq.training')->with('message', $this->done('Called off', 'The centre gets a message. Plan a new day soon.'));
    }

    public function finish(Request $request, string $training, TrainingDesk $desk): RedirectResponse
    {
        $this->allow($request, HqAbility::OpenCentres);
        $found = Training::query()->findOrFail($training);
        $data = $request->validate([
            'people' => ['required', 'integer', 'min:1', 'max:500'], 'results' => ['required', 'array:'.implode(',', $found->topics)], ...array_fill_keys(array_map(fn (string $t): string => "results.{$t}", $found->topics), ['required', Rule::in(array_keys(app(TrainingRules::class)->results))]), 'note' => ['nullable', 'string', 'max:300'],
        ], ['people.*' => 'How many came?', 'results*' => 'Say for each topic how it went.', 'note.*' => 'Keep it under 300 letters.']);
        $desk->finish($found, (int) $data['people'], $data['results'], trim($data['note'] ?? '') ?: null, $this->me($request));

        return to_route('hq.training')->with('message', $this->done('Written down', 'The team is asked now if they can work alone. You see the answers here.'));
    }
}
