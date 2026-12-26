<?php

declare(strict_types=1);

namespace App\Moving;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Patients\Patient;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Refusal;
use App\Start\StartRules;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Read, choose the columns, look, save. Nothing is saved as a patient before a person has looked, and it can be taken back. */
final readonly class ImportBook
{
    public const string UPDATE = 'import';

    private const int STEP = 200;

    /** What does not make a patient "used": the log, this list itself, and marks for sending. */
    private const array NOT_USED = ['activities', 'patient_import_rows'];

    public function __construct(private StartRules $rules, private ListReader $reader, private ColumnGuess $guess, private PersonReader $person, private PatientBook $patients, private ActivityLog $log) {}

    /** The file itself is never kept, only its lines, locked, until the end or for three days. */
    public function read(string $content, string $name, string $key, StaffMember $me): PatientImport
    {
        $known = PatientImport::query()->where('key', $key)->first();

        if ($known !== null) {
            return $known;
        }

        PatientImport::query()->whereIn('state', ['columns', 'checking', 'look', 'saving'])->exists() && throw new Refusal('There is a list that is not finished. Finish it, or throw it away.');
        $list = $this->reader->read($content);
        $fields = $this->guess->fields($list['names']);
        $columns = [];

        foreach ($list['names'] as $i => $title) {
            $samples = array_slice(array_values(array_unique(array_filter(array_column(array_slice($list['lines'], 0, 50), $i), fn (string $c): bool => $c !== ''))), 0, 3);
            $columns[] = ['name' => $title === '' ? 'Column '.($i + 1) : $title, 'samples' => $samples];
        }

        $born = array_search('birth_date', $fields, true);
        $import = PatientImport::create([
            'file' => mb_substr($name, 0, 120), 'columns' => $columns, 'fields' => $fields, 'date_order' => $this->guess->order($born === false ? [] : array_column($list['lines'], $born))['order'],
            'rows' => count($list['lines']), 'made_by' => $me->id, 'key' => $key,
        ]);

        foreach ($list['lines'] as $line => $cells) {
            ImportRow::create(['import_id' => $import->id, 'line' => $line, 'raw' => $cells]);
        }

        $this->log->centre($me, 'import.read', ['number' => (string) count($list['lines'])]);

        return $import;
    }

    /** @param  list<?string>  $fields */
    public function columns(PatientImport $import, array $fields, string $order, StaffMember $me): void
    {
        $now = $this->at($import, ['columns']);
        $fields = array_slice(array_pad($fields, count($now->columns ?? []), null), 0, count($now->columns ?? []));
        $chosen = array_filter($fields);
        count($chosen) === count(array_unique($chosen)) || throw ValidationException::withMessages(['fields' => 'Two columns are the same. Choose one of them.']);
        $has = fn (string $f): bool => in_array($f, $chosen, true);
        $has('full_name') || ($has('first_name') && $has('last_name')) || throw ValidationException::withMessages(['fields' => 'Choose the column with the first name and the one with the last name.']);
        $has('birth_date') || $has('id_number') || throw ValidationException::withMessages(['fields' => 'Choose the column with the birth date, or with the ID number.']);
        // The examples were only needed for choosing.
        $now->update(['fields' => $fields, 'date_order' => $order, 'state' => 'checking', 'columns' => null]);
        WorkOnImport::dispatch($now->centre_id, $now->id, $me->id)->afterCommit();
    }

    /** Called by the queue again and again, a few lines each time. False: it is finished. */
    public function step(PatientImport $import, Centre $centre, StaffMember $me): bool
    {
        $now = PatientImport::query()->lockForUpdate()->findOrFail($import->id);

        return match ($now->state) {
            'checking' => $this->check($now, $centre),
            'saving' => $this->save($now, $me),
            default => false,
        };
    }

    /** @param  list<string>  $take  Lines that look like somebody who is here, and are somebody else */
    public function choose(PatientImport $import, array $take, bool $all): void
    {
        $now = $this->at($import, ['look']);
        ImportRow::query()->where(['import_id' => $now->id, 'state' => 'maybe'])->update(['take' => false]);
        ImportRow::query()->where(['import_id' => $now->id, 'state' => 'maybe'])->when(! $all, fn ($q) => $q->whereKey($take))->update(['take' => true]);
    }

    public function start(PatientImport $import, StaffMember $me): void
    {
        $now = $this->at($import, ['look']);
        ImportRow::query()->where('import_id', $now->id)->where(fn ($q) => $q->where('state', 'ok')->orWhere('take', true))->exists() || throw new Refusal('No line can be saved. Correct the list and bring it in again.');
        $now->update(['state' => 'saving']);
        WorkOnImport::dispatch($now->centre_id, $now->id, $me->id)->afterCommit();
    }

    public function throwAway(PatientImport $import, StaffMember $me): void
    {
        $now = $this->at($import, ['columns', 'checking', 'look']);
        $this->forget($now, 'thrown');
        $this->log->centre($me, 'import.thrown');
    }

    /**
     * Takes away the patients of this list that nobody has used or changed since.
     *
     * @return array{gone: int, kept: int}
     */
    public function undo(PatientImport $import, StaffMember $me): array
    {
        $now = $this->at($import, ['done']);
        $now->done_at?->lt(now()->subDays($this->rules->import['undoDays'])) && throw new Refusal("This was more than {$this->rules->import['undoDays']} days ago.");
        $rows = ImportRow::query()->where(['import_id' => $now->id, 'state' => 'saved'])->whereNotNull('patient_id')->get();
        $gone = 0;

        foreach ($rows->chunk(self::STEP) as $some) {
            $ids = array_values($some->pluck('patient_id')->all());
            $used = array_fill_keys([...$this->used($ids), ...Patient::query()->withoutGlobalScope('real')->whereKey($ids)->whereRaw("updated_at > created_at + interval '1 second'")->pluck('id')->all()], true);
            $free = array_values(array_filter($ids, fn (?string $id): bool => ! isset($used[$id])));
            ImportRow::query()->where('import_id', $now->id)->whereIn('patient_id', $free)->update(['state' => 'undone', 'patient_id' => null]);
            ImportRow::query()->where('import_id', $now->id)->whereIn('patient_id', array_keys($used))->update(['state' => 'kept']);
            Patient::query()->withoutGlobalScope('real')->whereKey($free)->delete();
            $gone += count($free);
        }

        $now->update(['state' => 'undone']);
        $this->log->centre($me, 'import.undone', ['number' => (string) $gone]);

        return ['gone' => $gone, 'kept' => $rows->count() - $gone];
    }

    /** Lists that nobody finished in three days. */
    public function forgetOld(): int
    {
        $old = PatientImport::query()->whereIn('state', ['columns', 'checking', 'look', 'saving'])->where('created_at', '<', now()->subHours($this->rules->import['hoursKept']))->get();
        $old->each(fn (PatientImport $i) => $this->forget($i, $i->state === 'saving' ? 'done' : 'thrown'));

        return $old->count();
    }

    private function check(PatientImport $import, Centre $centre): bool
    {
        $rows = ImportRow::query()->where(['import_id' => $import->id, 'state' => 'new'])->orderBy('line')->limit(self::STEP)->get();

        if ($rows->isEmpty()) {
            $this->amongThemselves($import);
            $import->update(['state' => 'look']);

            return false;
        }

        $today = Country::of($centre->country)->today()->toDateString();

        foreach ($rows as $row) {
            $read = $this->person->read($row->raw ?? [], $import->fields ?? [], $import->date_order, $today, $centre->country);
            $state = $read['wrong'] === [] ? 'ok' : 'error';
            $words = [...$read['wrong'], ...$read['look']];

            if ($state === 'ok') {
                foreach ($this->patients->looksLike($this->details($read['person'])) as $double) {
                    $state = $double['sure'] || $state === 'same' ? 'same' : 'maybe';
                    $words[] = "{$double['why']} as file {$double['number']}.";
                }
            }

            // From here on only what somebody has chosen is kept. A column that was left out is gone.
            $row->update(['raw' => null, 'person' => $read['person'], 'state' => $state, 'words' => array_slice($words, 0, 6)]);
        }

        return true;
    }

    /** The same person twice in one list. The first line counts. */
    private function amongThemselves(PatientImport $import): void
    {
        $ids = $people = [];

        foreach (ImportRow::query()->where('import_id', $import->id)->whereIn('state', ['ok', 'maybe'])->orderBy('line')->lazyById(500, 'line') as $row) {
            $p = $row->person ?? [];
            $id = (string) ($p['id'] ?? '');

            if ($id !== '' && isset($ids[$id])) {
                $row->update(['state' => 'same', 'words' => [...$row->words, "Same ID number as line {$ids[$id]}."]]);

                continue;
            }

            foreach ($people[$p['born']] ?? [] as [$line, $name, $other]) {
                // Two different ID numbers are two people.
                if (($id === '' || $other === '' || $id === $other) && PatientBook::namesAlike($name, "{$p['first']} {$p['last']}")) {
                    $row->update(['state' => 'maybe', 'words' => [...$row->words, "Same birth date and almost the same name as line {$line}."]]);

                    break;
                }
            }

            $id === '' || $ids[$id] = $row->line;
            $people[$p['born']][] = [$row->line, "{$p['first']} {$p['last']}", $id];
        }
    }

    private function save(PatientImport $import, StaffMember $me): bool
    {
        $rows = ImportRow::query()->where('import_id', $import->id)->where(fn ($q) => $q->where('state', 'ok')->orWhere(fn ($m) => $m->where(['state' => 'maybe', 'take' => true])))->orderBy('line')->limit(self::STEP)->get();

        if ($rows->isEmpty()) {
            $this->forget($import, 'done');
            $this->log->centre($me, 'import.saved', ['number' => (string) ImportRow::query()->where(['import_id' => $import->id, 'state' => 'saved'])->count()]);

            return false;
        }

        foreach ($this->patients->bringIn(array_map(fn (ImportRow $r): array => [$this->details($r->person ?? []), (string) ($r->person['old'] ?? '')], $rows->all()), $me) as $i => $id) {
            // Somebody registered the same ID number since we looked.
            $rows[$i]->update($id === null ? ['state' => 'same', 'words' => ['This ID number was registered in the meantime.'], 'take' => false] : ['state' => 'saved', 'patient_id' => $id]);
        }

        return true;
    }

    private function forget(PatientImport $import, string $state): void
    {
        ImportRow::query()->where('import_id', $import->id)->whereIn('state', ['new', 'ok', 'maybe'])->update(['state' => 'left']);
        ImportRow::query()->where('import_id', $import->id)->update(['raw' => null, 'person' => null]);
        $import->update(['state' => $state, 'columns' => null, 'done_at' => $state === 'done' ? now() : null]);
    }

    /** @param  list<string>  $states */
    private function at(PatientImport $import, array $states): PatientImport
    {
        $now = PatientImport::query()->lockForUpdate()->findOrFail($import->id);

        return in_array($now->state, $states, true) ? $now : throw new Refusal('This list is at another step now. Open the page again.');
    }

    /** @param  array<string, mixed>  $p */
    private function details(array $p): PatientDetails
    {
        // Nobody has asked these people about messages yet, so nothing is sent to them.
        return new PatientDetails($p['first'], $p['last'], $p['born'], $p['sex'], $p['kind'], $p['id'], $p['phone'], $p['aid'] === null ? 'cash' : 'medical_aid', $p['aid'], null);
    }

    /**
     * Every table of the database that names a patient is asked, also one that somebody adds later.
     *
     * @param  list<?string>  $ids
     * @return list<string>
     */
    private function used(array $ids): array
    {
        $tables = array_values(array_diff(array_map(strval(...), array_column(DB::select("select table_name as name from information_schema.columns where table_schema = 'public' and column_name = 'patient_id'"), 'name')), self::NOT_USED));

        return array_values(array_unique(array_map(strval(...), array_merge(...array_map(fn (string $t): array => DB::table($t)->whereIn('patient_id', $ids)->distinct()->pluck('patient_id')->all(), $tables)))));
    }
}
