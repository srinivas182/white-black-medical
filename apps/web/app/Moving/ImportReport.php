<?php

declare(strict_types=1);

namespace App\Moving;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Start\StartRules;
use Illuminate\Support\Carbon;

final readonly class ImportReport
{
    private const int SHOWN = 100;

    public function __construct(private StartRules $rules, private ColumnGuess $guess) {}

    /** @return list<array<string, mixed>> */
    public function all(Centre $centre): array
    {
        $names = StaffMember::query()->pluck('name', 'id');

        return array_values(PatientImport::query()->latest()->limit(20)->get()->map(fn (PatientImport $i): array => $this->head($i, (string) $names->get($i->made_by), $centre))->all());
    }

    /** @return array<string, mixed> */
    public function file(PatientImport $import, string $only, Centre $centre): array
    {
        $counts = ImportRow::query()->toBase()->where('import_id', $import->id)->selectRaw('state, count(*) as n')->groupBy('state')->pluck('n', 'state');
        $n = fn (string $s): int => (int) ($counts[$s] ?? 0);
        $fields = $import->fields ?? [];
        $born = array_search('birth_date', $fields, true);
        $state = in_array($only, ['error', 'maybe', 'same', 'ok', 'saved', 'left', 'kept'], true) ? $only : ($n('error') > 0 ? 'error' : ($n('maybe') > 0 ? 'maybe' : 'ok'));
        $zone = Country::of($centre->country)->timezone;
        $here = fn (Carbon $at): string => $at->copy()->setTimezone($zone)->format('Y-m-d H:i');
        $order = $born === false || $import->state !== 'columns' ? ['sure' => false] : $this->guess->order(array_values(array_map(fn (ImportRow $r): string => $r->raw[$born] ?? '', ImportRow::query()->where('import_id', $import->id)->orderBy('line')->limit(300)->get()->all())));

        return [
            ...$this->head($import, (string) StaffMember::query()->whereKey($import->made_by)->value('name'), $centre),
            'columns' => array_map(fn (array $c, int $i): array => ['index' => $i, 'name' => $c['name'], 'samples' => $c['samples'], 'field' => $fields[$i] ?? null], $import->columns ?? [], array_keys($import->columns ?? [])),
            'order' => $import->date_order, 'sure' => $order['sure'],
            'counts' => ['ok' => $n('ok'), 'error' => $n('error'), 'maybe' => $n('maybe'), 'same' => $n('same'), 'saved' => $n('saved'), 'left' => $n('left'), 'kept' => $n('kept'), 'undone' => $n('undone'), 'checked' => $import->rows - $n('new')],
            'only' => $state,
            'lines' => array_values(ImportRow::query()->where(['import_id' => $import->id, 'state' => $state])->orderBy('line')->limit(self::SHOWN)->get()->map(fn (ImportRow $r): array => [
                'id' => $r->id, 'line' => $r->line, 'state' => $r->state, 'name' => trim(($r->person['first'] ?? '').' '.($r->person['last'] ?? '')), 'born' => $r->person['born'] ?? '', 'words' => $r->words, 'take' => $r->take,
            ])->all()),
            'until' => $here($import->created_at->copy()->addHours($this->rules->import['hoursKept'])), 'undoUntil' => $import->done_at === null ? null : $here($import->done_at->copy()->addDays($this->rules->import['undoDays'])),
        ];
    }

    /** Line numbers and what to correct, to open next to the old list. No name and no number of anybody. */
    public function problems(PatientImport $import): string
    {
        $out = "Line,What to correct\r\n";

        foreach (ImportRow::query()->where('import_id', $import->id)->whereIn('state', ['error', 'maybe', 'same', 'left'])->orderBy('line')->lazyById(500, 'line') as $row) {
            $out .= $row->line.',"'.str_replace('"', '""', implode(' ', $row->words))."\"\r\n";
        }

        return $out;
    }

    /** @return array<string, mixed> */
    private function head(PatientImport $i, string $by, Centre $centre): array
    {
        return [
            'id' => $i->id, 'file' => $i->file, 'state' => $i->state, 'by' => $by, 'at' => $i->created_at->copy()->setTimezone(Country::of($centre->country)->timezone)->format('Y-m-d H:i'), 'rows' => $i->rows,
            'saved' => ImportRow::query()->where('import_id', $i->id)->whereIn('state', ['saved', 'kept'])->count(), 'mayUndo' => $i->state === 'done' && $i->done_at?->gte(now()->subDays($this->rules->import['undoDays'])) === true,
        ];
    }
}
