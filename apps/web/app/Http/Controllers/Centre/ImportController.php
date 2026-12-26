<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Moving\ImportBook;
use App\Moving\ImportReport;
use App\Moving\PatientImport;
use App\Start\StartRules;
use App\Updates\Updates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as Answer;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** An old list of patients: read, choose the columns, look, save, take back. */
final class ImportController extends CentreController
{
    public function index(Request $request, ImportReport $report): Response
    {
        $this->open($request);

        return Inertia::render('centre/Imports', [...$this->frame($request), 'imports' => $report->all($this->centre($request))]);
    }

    public function store(Request $request, ImportBook $book, StartRules $rules): RedirectResponse
    {
        $this->open($request);
        $request->validate(['key' => ['required', 'uuid'], 'file' => ['required', 'file', 'max:'.intdiv($rules->import['mostBytes'], 1000)], 'may' => ['accepted']], ['file.required' => 'Choose the list that you saved as CSV.', 'file.*' => 'This file is too big. Cut it into two.', 'may.*' => 'Say first that these are patients of this centre.']);
        $file = $request->file('file');
        $import = $book->read($file instanceof UploadedFile ? (string) $file->get() : '', $file instanceof UploadedFile ? $file->getClientOriginalName() : '', $request->string('key')->toString(), $this->me($request));

        return to_route('centre.import.show', $import->id)->with('message', $this->done("{$import->rows} lines are read", 'Nothing is saved yet. First look if the columns are right.'));
    }

    public function show(Request $request, ImportReport $report): Response
    {
        $this->open($request);

        return Inertia::render('centre/Import', [...$this->frame($request), 'file' => $report->file($this->import($request), $request->string('only')->toString(), $this->centre($request))]);
    }

    public function columns(Request $request, ImportBook $book, StartRules $rules): RedirectResponse
    {
        $this->open($request);
        $said = $request->validate(['fields' => ['required', 'array', 'max:60'], 'fields.*' => ['nullable', Rule::in(array_keys($rules->import['fields']))], 'order' => ['required', Rule::in(['dmy', 'mdy', 'ymd'])]]);
        $book->columns($import = $this->import($request), array_values($said['fields']), $said['order'], $this->me($request));

        return to_route('centre.import.show', $import->id);
    }

    public function save(Request $request, ImportBook $book): RedirectResponse
    {
        $this->open($request);
        $said = $request->validate(['take' => ['array', 'max:5000'], 'take.*' => ['uuid'], 'all' => ['boolean']]);
        $import = $this->import($request);
        $book->choose($import, array_values($said['take'] ?? []), (bool) ($said['all'] ?? false));
        $book->start($import, $this->me($request));

        return to_route('centre.import.show', $import->id);
    }

    public function throwAway(Request $request, ImportBook $book): RedirectResponse
    {
        $this->open($request);
        $book->throwAway($this->import($request), $this->me($request));

        return to_route('centre.import')->with('message', $this->done('Thrown away', 'No patient was saved, and the lines are gone.'));
    }

    public function undo(Request $request, ImportBook $book): RedirectResponse
    {
        $this->open($request);
        $result = $book->undo($import = $this->import($request), $this->me($request));

        return to_route('centre.import.show', $import->id)->with('message', $this->done("{$result['gone']} files are taken back", $result['kept'] === 0 ? 'Your centre is as before.' : "{$result['kept']} stay: somebody has used or changed them since."));
    }

    public function problems(Request $request, ImportReport $report): Answer
    {
        $this->open($request);

        return response($report->problems($this->import($request)), 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="lines-to-correct.csv"', 'Cache-Control' => 'no-store, private']);
    }

    private function import(Request $request): PatientImport
    {
        return PatientImport::query()->findOrFail($this->named($request, 'import'));
    }

    private function open(Request $request): void
    {
        $this->allow($request, Ability::BringInPatients);
        abort_unless(app(Updates::class)->has(ImportBook::UPDATE, $this->centre($request)), 404);
    }
}
