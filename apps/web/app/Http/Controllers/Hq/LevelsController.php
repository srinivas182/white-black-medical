<?php

declare(strict_types=1);

namespace App\Http\Controllers\Hq;

use App\Access\HqAbility;
use App\Care\Measures;
use App\Care\WarningLevels;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Warning levels work only after a doctor approved exactly these numbers. */
final class LevelsController extends HqController
{
    public function index(Request $request, WarningLevels $levels, Measures $measures): Response
    {
        $this->allow($request, HqAbility::SetWarningLevels);

        return Inertia::render('hq/Levels', [...$this->frame($request), 'levels' => $levels->levels, 'approval' => $levels->approval(), 'measures' => array_values($measures->all), 'awake' => $measures->awake]);
    }

    public function approve(Request $request, WarningLevels $levels): RedirectResponse
    {
        $this->allow($request, HqAbility::SetWarningLevels);
        $data = $request->validate(
            ['doctor' => ['required', 'string', 'min:5', 'max:120'], 'registration' => ['required', 'string', 'regex:/^[A-Za-z]{2,4}\s?\d{5,8}$/'], 'note' => ['required', 'string', 'min:10', 'max:300'], 'read' => ['accepted']],
            ['doctor.*' => 'Type the full name of the doctor.', 'registration.*' => 'Type the HPCSA number, for example MP0123456.', 'note.*' => 'Write where the signed approval is kept, and its date.', 'read.*' => 'The doctor must have seen each number and each limit.'],
        );
        $levels->approve(trim((string) $data['doctor']), strtoupper(str_replace(' ', '', (string) $data['registration'])), trim((string) $data['note']), $this->me($request));

        return to_route('hq.levels')->with('message', $this->done('The levels are on', 'All centres see the signs on new measurements.'));
    }

    public function stop(Request $request, WarningLevels $levels): RedirectResponse
    {
        $this->allow($request, HqAbility::SetWarningLevels);
        $note = $request->validate(['note' => ['required', 'string', 'min:5', 'max:300']], ['note.*' => 'Say why, in a few words.'])['note'];
        $levels->stop(trim((string) $note), $this->me($request));

        return to_route('hq.levels')->with('message', $this->done('The levels are off', 'New measurements get no sign. Old ones keep what was shown.'));
    }
}
