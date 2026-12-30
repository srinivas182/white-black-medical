<?php

declare(strict_types=1);

namespace App\LocalRules;

use App\Access\Ability;
use App\Access\RoleBook;
use App\Activity\ActivityLog;
use App\Bills\BillSettings;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Look\Looks;
use App\Patients\Patient;
use App\Refusal;
use App\Updates\Updates;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Fills and signs a paper that the country asks for. */
final readonly class PaperDesk
{
    public function __construct(private Updates $updates, private LocalRules $rules, private RegisterDesk $register, private RoleBook $roles, private Looks $looks, private ActivityLog $log) {}

    public function on(Centre $centre): bool
    {
        return $this->updates->has(LocalRules::UPDATE, $centre);
    }

    public static function may(StaffMember $me, CountryForm $f): bool
    {
        return $me->may($f->who === 'doctor' ? Ability::SignLocalAsDoctor : Ability::WriteLocalPapers);
    }

    /** @param  array<string, mixed>  $answers */
    public function sign(string $form, Patient $patient, array $answers, string $key, Centre $centre, StaffMember $me): LocalPaper
    {
        return DB::transaction(function () use ($form, $patient, $answers, $key, $centre, $me): LocalPaper {
            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["local-papers:{$centre->id}"]);

            // The same tap twice is one paper.
            if (($same = LocalPaper::query()->find($key)) !== null) {
                return $same;
            }

            $f = CountryForm::inUse($centre->country)->find($form) ?? throw new Refusal('This paper is not used any more. Look for the new one.');
            self::may($me, $f) || throw new Refusal('This paper has to be signed by '.mb_strtolower($this->rules->who[$f->who]).'.');
            $patient->unchecked && throw new Refusal('Look at the papers of this patient first. Then the name is right.');
            $lines = [];
            $errors = [];

            foreach ($f->fields as $x) {
                $said = $answers[$x['key']] ?? null;
                $value = $x['kind'] === 'tick' ? ($said === true ? 'Yes' : 'No') : (is_string($said) ? trim($said) : '');
                $error = $this->wrong($x, $value);
                $error === null || $errors["answers.{$x['key']}"] = $error;
                $lines[] = ['label' => $x['label'], 'kind' => $x['kind'], 'value' => $value];
            }

            $errors === [] || throw ValidationException::withMessages($errors);
            $paper = LocalPaper::create([
                'id' => $key, 'number' => (int) LocalPaper::query()->max('number') + 1, 'form_id' => $f->id, 'patient_id' => $patient->id, 'made_by' => $me->id,
                // As it is today. A new address or a new form changes nothing on a signed paper.
                'body' => ['title' => $f->title, 'source' => $f->source, 'fields' => $lines, 'patient' => ['name' => $patient->name(), 'born' => $patient->birth_date, 'id' => $patient->id_number, 'file' => $patient->file_number],
                    'signer' => $me->name, 'work' => implode(', ', array_map($this->roles->title(...), $me->roles)), 'register' => $this->register->numberOf($me), 'centre' => $this->looks->of($centre)->name(), 'address' => (string) BillSettings::current()->address],
            ]);
            $this->log->centre($me, 'local.signed', ['title' => $f->title, 'person' => $patient->name()], patientId: $patient->id);

            return $paper;
        });
    }

    public function back(string $id, string $why, StaffMember $me): LocalPaper
    {
        $p = LocalPaper::query()->findOrFail($id);
        $p->back_at === null || throw new Refusal('This paper is taken back already.');
        $p->made_by === $me->id || $me->may(Ability::SignLocalAsDoctor) || abort(403);
        $p->update(['back_at' => now(), 'back_by' => $me->id, 'back_why' => $why]);
        $this->log->centre($me, 'local.back', ['title' => $p->body['title']], patientId: $p->patient_id);

        return $p;
    }

    /** @param  array{key: string, label: string, kind: string, must: bool, options: list<string>}  $x */
    private function wrong(array $x, string $value): ?string
    {
        if ($value === '' || ($x['kind'] === 'tick' && $value === 'No')) {
            return $x['must'] ? ($x['kind'] === 'tick' ? 'Tick it, or do not sign.' : 'This paper needs an answer here.') : null;
        }

        return match (true) {
            mb_strlen($value) > $this->rules->number('answer') => 'This is too long.',
            $x['kind'] === 'date' && (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1 || ! checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4))) => 'Choose a day.',
            $x['kind'] === 'number' && preg_match('/^-?\d{1,9}([.,]\d{1,3})?$/', $value) !== 1 => 'Write a number.',
            $x['kind'] === 'choice' && ! in_array($value, $x['options'], true) => 'Choose one of the list.',
            default => null
        };
    }
}
