<?php

declare(strict_types=1);

namespace App\Exchange;

use App\Care\CareBook;
use App\Care\VitalSigns;
use App\Centres\Centre;
use App\Country\Country;
use App\Lab\LabResult;
use App\Lab\LabWork;
use App\Notes\NoteReport;
use App\Patients\Patient;
use App\Scripts\Prescription;
use Illuminate\Support\Carbon;

/**
 * Collects what one patient lets one system read. Never more than the patient could read in the own account:
 * a result only after a doctor has shown it, a note only when it was opened, and nothing with the words of ExchangeRules::staysHere.
 */
final readonly class FhirBook
{
    public function __construct(private ExchangeRules $rules, private FhirShapes $shapes, private NoteReport $notes, private Measuring $measuring) {}

    /** @return array<string, mixed> */
    public function patient(ExchangeYes $yes, Patient $p, string $centre): array
    {
        return $this->shapes->patient($yes->id, ['first' => $p->first_name, 'last' => $p->last_name, 'sex' => $p->sex, 'born' => $p->birth_date, 'file' => $p->file_number, 'centre' => $centre]);
    }

    /**
     * @param  list<string>  $kinds  What the system may read and the patient said yes to
     * @return list<array<string, mixed>> The newest first
     */
    public function of(string $type, array $kinds, ExchangeYes $yes, Patient $patient, Centre $centre, string $name): array
    {
        $files = CareBook::files($patient);
        $has = fn (string $kind): bool => in_array($kind, $kinds, true);
        $found = match ($type) {
            'Observation' => [...($has('measured') ? $this->measured($files, $yes->id, $centre) : []), ...($has('results') ? array_merge(...array_column($this->results($files, $yes->id, $centre), 'values')) : [])],
            'DiagnosticReport' => $has('results') ? array_column($this->results($files, $yes->id, $centre), 'report') : [],
            'AllergyIntolerance' => $has('allergies') ? $this->allergies($files, $yes->id) : [],
            'MedicationRequest' => $has('medicines') ? $this->medicines($files, $yes->id, $centre) : [],
            'Condition' => $has('conditions') ? $this->conditions($files, $yes->id, $centre, $name) : [],
            default => [],
        };

        return $found;
    }

    /**
     * @param  list<string>  $files
     * @return list<array<string, mixed>>
     */
    private function measured(array $files, string $patient, Centre $centre): array
    {
        $sets = VitalSigns::query()->with('person')->whereIn('patient_id', $files)->orderByDesc('taken_at')->limit($this->rules->number('mostRecords'))->get()->toBase();
        $replaced = $sets->pluck('corrects_id')->filter()->flip();

        return array_merge(...array_values($sets->reject(fn (VitalSigns $v): bool => $v->values === [] || $replaced->has($v->id))
            ->map(fn (VitalSigns $v): array => $this->shapes->measured($v->id, $patient, $v->values, $this->measuring->measures, $this->measuring->awake, $this->at($v->taken_at, $centre), $v->person->name))->all()));
    }

    /**
     * @param  list<string>  $files
     * @return list<array{report: array<string, mixed>, values: list<array<string, mixed>>}>
     */
    private function results(array $files, string $patient, Centre $centre): array
    {
        // Shown to the patient, and still the one that counts. Tests with rules of their own, such as HIV, never.
        $works = LabWork::query()->whereIn('patient_id', $files)->where('careful', false)->whereNotNull('shown_id')->whereColumn('shown_id', 'released_id')->orderByDesc('shown_at')->limit($this->rules->number('mostRecords'))->get()->toBase();
        $results = LabResult::query()->whereKey($works->pluck('shown_id')->all())->get()->keyBy('id');
        $found = [];

        foreach ($works as $w) {
            $r = $results->get($w->shown_id);

            if ($r === null || $this->rules->staysHere(implode(' ', [$w->test, $r->words, ...array_column($r->values, 'name')]))) {
                continue;
            }

            $at = $this->at($w->released_at ?? $r->created_at, $centre);
            $values = array_map(fn (array $v, int $i): array => $this->shapes->result("{$r->id}-{$i}", $patient, $v, $r->version > 1, $at), $r->values, array_keys($r->values));
            $found[] = ['report' => $this->shapes->report($w->id, $patient, $w->test, array_column($values, 'id'), $r->words, $r->version > 1, $at), 'values' => $values];
        }

        return $found;
    }

    /**
     * What stands on the last prescription. "None" is left out: a missing line here never means that there is no allergy.
     *
     * @param  list<string>  $files
     * @return list<array<string, mixed>>
     */
    private function allergies(array $files, string $patient): array
    {
        $last = Prescription::query()->with('person')->whereIn('patient_id', $files)->orderByDesc('number')->first();
        $words = trim((string) ($last?->read()['allergies'] ?? ''));

        return $last === null || $this->noAllergy($words) ? [] : [$this->shapes->allergy($last->id, $patient, $words, $last->day, $last->person->name)];
    }

    /** Only when nothing else stands there. No word is ever held back here: a missing allergy can kill. */
    private function noAllergy(string $words): bool
    {
        return preg_match('/^(asked[,.:]?\s*)?(no|none|nil|nothing|geen|nkda|not)?\s*(known)?\s*(allerg\w*)?\s*(known)?\W*$/i', $words) === 1;
    }

    /**
     * @param  list<string>  $files
     * @return list<array<string, mixed>>
     */
    private function medicines(array $files, string $patient, Centre $centre): array
    {
        $today = Country::of($centre->country)->today()->toDateString();
        $found = [];

        foreach (Prescription::query()->with(['person', 'given'])->whereIn('patient_id', $files)->orderByDesc('number')->limit($this->rules->number('mostRecords'))->get() as $p) {
            foreach ($p->read()['items'] as $i => $item) {
                $this->rules->staysHere("{$item['name']} {$item['how']}") || $found[] = $this->shapes->medicine("{$p->id}-{$i}", $patient, $item, $p->state($today), $p->day, $p->person->name);
            }
        }

        return $found;
    }

    /**
     * @param  list<string>  $files
     * @return list<array<string, mixed>>
     */
    private function conditions(array $files, string $patient, Centre $centre, string $name): array
    {
        $found = [];

        foreach ($this->notes->forPatient($files, $centre, $name) as $note) {
            $parts = array_column($note['parts'] ?? [], 'text', 'key');
            // Another part of the same note can tell what this one leaves out.
            isset($parts['think']) && ! $this->rules->staysHere(implode(' ', $parts)) && $found[] = $this->shapes->condition($note['id'], $patient, $parts['think'], substr($note['at'], 0, 10), (string) $note['by']);
        }

        return $found;
    }

    private function at(Carbon $at, Centre $centre): string
    {
        return $at->copy()->setTimezone(Country::of($centre->country)->timezone)->toIso8601String();
    }
}
