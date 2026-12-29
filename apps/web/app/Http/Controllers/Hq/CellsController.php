<?php

declare(strict_types=1);

namespace App\Http\Controllers\Hq;

use App\Access\HqAbility;
use App\Watch\CellTalk;
use App\Watch\NextPlace;
use App\Watch\WatchReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The other cells: do they live, how full are they, and which program do they have. */
final class CellsController extends HqController
{
    public function index(Request $request, WatchReport $report, NextPlace $place): Response
    {
        $this->allow($request, HqAbility::HandleUpdates);

        return Inertia::render('hq/Cells', [...$this->frame($request), 'cells' => $report->cells(), 'place' => $place->find(), 'secret' => $request->session()->get('cell_secret')]);
    }

    public function store(Request $request, CellTalk $talk): RedirectResponse
    {
        $this->allow($request, HqAbility::HandleUpdates);
        $https = app()->isProduction() ? 'https' : 'https?';
        $data = $request->validate([
            'name' => ['required', 'string', 'regex:/^[a-z0-9-]{2,30}$/'], 'title' => ['required', 'string', 'max:80'],
            'address' => ['required', 'string', 'max:200', "regex:~^{$https}://[a-z0-9.-]+(:\\d{2,5})?$~"], 'secret' => ['nullable', 'string', 'regex:/^[0-9a-f]{64}$/'],
        ], ['name.*' => 'Small letters, numbers and a line, for example za-2. It stands in PLATFORM_CELL of that cell.', 'title.*' => 'Give it a name that people understand.', 'address.*' => 'Type the address without a page, for example https://za2.example.co.za', 'secret.*' => 'The secret has 64 letters and numbers. Copy all of it.']);
        $secret = $talk->add($data['name'], trim($data['title']), $data['address'], $data['secret'] ?? null, $this->me($request));

        return to_route('hq.cells')->with('cell_secret', isset($data['secret']) ? null : ['cell' => $data['name'], 'word' => $secret])
            ->with('message', $this->done('It is on the list', isset($data['secret']) ? 'Within a minute both cells know if the other one lives.' : 'Now add this cell on the other side, with the secret below.'));
    }

    /** Only this cell: each cell says it about itself, and the others hear it within a minute. */
    public function group(Request $request, CellTalk $talk): RedirectResponse
    {
        $this->allow($request, HqAbility::HandleUpdates);
        $said = $request->validate(['name' => ['nullable', 'string', 'max:80'], 'why' => ['required', 'string', 'min:5', 'max:200']], ['why.*' => 'Say why, and where the contract is.']);
        $name = str($said['name'] ?? '')->squish()->toString();
        $talk->onlyFor($name === '' ? null : $name, trim($said['why']), $this->me($request));

        return to_route('hq.cells')->with('message', $name === '' ? $this->done('This cell is for everybody', 'New centres can come here again.') : $this->done("Only for {$name}", 'No other centre can be opened here from now on.'));
    }

    public function remove(Request $request, string $cell, CellTalk $talk): RedirectResponse
    {
        $this->allow($request, HqAbility::HandleUpdates);
        $talk->remove($cell, trim($request->validate(['why' => ['required', 'string', 'min:5', 'max:300']], ['why.*' => 'Say why, in a few words.'])['why']), $this->me($request));

        return to_route('hq.cells')->with('message', $this->done('Taken off the list', 'The cell goes on working. We only do not watch it any more.'));
    }
}
