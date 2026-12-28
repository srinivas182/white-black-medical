<?php

declare(strict_types=1);

namespace App\Patients;

use App\Activity\ActivityLog;
use App\Centres\StaffMember;
use App\Country\IdNumbers;
use App\Identity\Phone;
use App\Refusal;
use App\Tenancy\CentreContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** The patients of the current centre: register, correct, find, open. */
final readonly class PatientBook
{
    public function __construct(private SearchMarks $marks, private ActivityLog $log, private CentreContext $context) {}

    /** @param  list<string>  $notSame  Patients that were shown as a possible double, and are somebody else. */
    public function register(PatientDetails $details, array $notSame, ?int $seconds, StaffMember $by): Patient
    {
        $this->oneAtATime();
        $this->refuseDoubles($details, $notSame, null);

        $patient = Patient::create([
            ...$this->columns($details),
            'file_number' => (int) Patient::query()->withoutGlobalScope('real')->max('file_number') + 1,
            'seconds' => $seconds === null ? null : max(1, min($seconds, 3600)),
            'registered_by' => $by->id,
        ]);
        $this->log->centre($by, 'patient.registered', ['person' => $patient->name(), 'not_same' => (string) count($notSame)], patientId: $patient->id);

        return $patient;
    }

    /** @param  list<string>  $notSame */
    public function correct(Patient $patient, PatientDetails $details, array $notSame, StaffMember $by): void
    {
        $this->oneAtATime();
        $this->refuseDoubles($details, $notSame, $patient);

        $before = $this->plain($patient);
        $patient->update($this->columns($details));
        $changed = array_keys(array_filter($this->plain($patient), fn (mixed $value, string $key): bool => $value !== $before[$key], ARRAY_FILTER_USE_BOTH));

        if ($changed !== []) {
            // The log says what kind of thing changed. The old value stays out of it.
            $this->log->centre($by, 'patient.corrected', ['person' => $patient->name(), 'what' => implode(', ', $changed)], patientId: $patient->id);
        }
    }

    /** Somebody wrote STOP. It counts for everybody in this centre with this phone number. */
    public function stopMessages(string $phone): void
    {
        foreach (Patient::query()->where('phone_mark', $this->marks->of('phone', $phone))->where(fn ($q) => $q->whereNull('messages')->orWhere('messages', '<>', 'stop'))->get() as $patient) {
            $patient->update(['messages' => 'stop']);
            $this->log->centre(null, 'patient.stopped_messages', ['person' => $patient->name()], $patient->name(), $patient->id);
        }
    }

    /** Opens a file and writes down who did. Several clicks in a row are one visit. */
    public function open(string $id, StaffMember $by): Patient
    {
        $patient = Patient::query()->findOrFail($id);
        $this->log->centreOnce($by, 'patient.opened', ['person' => $patient->name()], $id);

        return $patient;
    }

    /**
     * By name, phone number, ID number or file number. Without text: the newest.
     *
     * @return Collection<int, Patient>
     */
    public function find(string $typed, string $country): Collection
    {
        $typed = trim($typed);
        $query = Patient::query()->latest()->orderByDesc('file_number')->limit(20);

        if ($typed === '') {
            return $query->get()->toBase();
        }

        $digits = preg_replace('/[\s+().-]/', '', $typed) ?? '';

        if (ctype_digit($digits)) {
            $marks = array_filter([$this->phoneMark($typed, $country), $this->marks->of('id', $digits)]);
            $query->where(function ($q) use ($marks, $digits, $typed): void {
                $q->whereIn('phone_mark', $marks)->orWhereIn('id_mark', $marks);

                if (strlen($digits) <= 8) {
                    $q->orWhere('file_number', (int) $digits);
                }

                $q->orWhere('old_number', $typed);
            });

            return $query->get()->toBase();
        }

        $names = $this->marks->typed($typed);

        // A passport number has letters and numbers.
        $query->where(function ($q) use ($names, $typed): void {
            $q->where('id_mark', $this->marks->of('id', mb_strtoupper(IdNumbers::clean($typed))))->orWhere('old_number', $typed);

            if ($names !== []) {
                $q->orWhereRaw('name_marks @> ?::text[]', [self::textArray($names)]);
            }
        });

        return $query->get()->toBase();
    }

    /**
     * By the patient, online. Nothing is said about files that exist: that would tell a stranger who comes here.
     * The ID waits next to the file until the desk has seen it.
     */
    public function registerSelf(PatientDetails $details, ?string $messages): Patient
    {
        $this->oneAtATime();
        $without = new PatientDetails($details->firstName, $details->lastName, $details->birthDate, $details->sex, 'none', null, $details->phone, $details->payer, $details->medicalAid, $messages);
        $patient = Patient::create([
            ...$this->columns($without), 'file_number' => (int) Patient::query()->withoutGlobalScope('real')->max('file_number') + 1, 'unchecked' => true,
            'typed_id' => $details->idNumber === null ? null : ['kind' => $details->idKind, 'number' => $details->idNumber],
        ]);
        $this->log->centre(null, 'patient.registered_online', ['person' => $patient->name()], 'A patient, online', $patient->id);

        return $patient;
    }

    /** @return list<array<string, mixed>> */
    public function maybeSame(Patient $patient): array
    {
        return array_values(array_filter($this->doubles($this->detailsOf($patient, $patient->typed_id), $patient), fn (array $d): bool => ! $d['unchecked']));
    }

    /** @param  ?array{kind: string, number: string}  $id */
    public function confirm(Patient $patient, ?array $id, StaffMember $by): void
    {
        $this->oneAtATime();
        $details = $this->detailsOf($patient, $id);
        $same = array_filter($this->doubles($details, $patient), fn (array $d): bool => $d['sure']);

        if ($same !== []) {
            throw new Refusal('Another file has this ID number: file '.implode(', ', array_column($same, 'number')).'. Choose that file.');
        }

        $patient->update([...$this->columns($details), 'unchecked' => false, 'typed_id' => null]);
    }

    public function hasBirthDate(string $patientId, string $day): bool
    {
        return Patient::query()->find($patientId)?->birth_date === $day;
    }

    /** @param  ?array{kind: string, number: string}  $id */
    private function detailsOf(Patient $p, ?array $id): PatientDetails
    {
        return new PatientDetails($p->first_name, $p->last_name, $p->birth_date, $p->sex, $id['kind'] ?? $p->id_kind, $id['number'] ?? $p->id_number, $p->phone, $p->payer, $p->medical_aid, null);
    }

    /**
     * For a list from another system: who is here already?
     *
     * @return list<array{id: string, number: int, name: string, birthDate: string, why: string, sure: bool, unchecked: bool}>
     */
    public function looksLike(PatientDetails $details): array
    {
        return $this->doubles($details, null);
    }

    /**
     * Many patients of an old list, after a person has looked at each warning.
     *
     * @param  array<int, array{PatientDetails, string}>  $people  With the file number of the old system
     * @return array<int, ?string> The new files. Null: this ID number is here already
     */
    public function bringIn(array $people, StaffMember $by): array
    {
        $this->oneAtATime();
        $number = (int) Patient::query()->withoutGlobalScope('real')->max('file_number');
        $known = array_fill_keys(Patient::query()->withoutGlobalScope('real')->whereIn('id_mark', array_values(array_filter(array_map(fn (array $p): ?string => $p[0]->idNumber === null ? null : $this->marks->of('id', $p[0]->idNumber), $people))))->pluck('id_mark')->all(), true);
        $made = [];

        foreach ($people as $i => [$details, $old]) {
            $columns = $this->columns($details);
            $made[$i] = $columns['id_mark'] !== null && isset($known[$columns['id_mark']]) ? null : Patient::create([...$columns, 'file_number' => ++$number, 'old_number' => $old === '' ? null : $old, 'registered_by' => $by->id])->id;
            $columns['id_mark'] === null || $known[$columns['id_mark']] = true;
        }

        return $made;
    }

    /** @param  list<string>  $notSame */
    private function refuseDoubles(PatientDetails $d, array $notSame, ?Patient $self): void
    {
        $doubles = array_values(array_filter($this->doubles($d, $self), fn (array $x): bool => $x['sure'] || ! in_array($x['id'], $notSame, true)));

        if ($doubles !== []) {
            throw new DoublesFound($doubles);
        }
    }

    /** @return list<array{id: string, number: int, name: string, birthDate: string, why: string, sure: bool, unchecked: bool}> */
    private function doubles(PatientDetails $d, ?Patient $self): array
    {
        $doubles = [];
        $candidates = Patient::query()
            ->when($self, fn ($q) => $q->whereKeyNot($self?->id))
            ->where(function ($q) use ($d): void {
                $q->where('birth_mark', $this->marks->of('birth', $d->birthDate));
                $d->idNumber === null ?: $q->orWhere('id_mark', $this->marks->of('id', $d->idNumber));
                $d->phone === null ?: $q->orWhere('phone_mark', $this->marks->of('phone', $d->phone));
                $q->orWhereRaw('name_marks @> ?::text[]', [self::textArray($this->marks->typed("{$d->firstName} {$d->lastName}"))]);
            })->limit(200)->get();

        foreach ($candidates as $p) {
            $sameId = $d->idNumber !== null && $p->id_number === $d->idNumber;
            $why = match (true) {
                $sameId => 'Same ID number',
                // Two different valid ID numbers are two people, also when names look alike.
                $d->idNumber !== null && $p->id_number !== null && $d->idKind === $p->id_kind => null,
                $p->birth_date === $d->birthDate && $this->alike($p, $d) => 'Same birth date and almost the same name',
                $d->phone !== null && $p->phone === $d->phone && $this->alike($p, $d) => 'Same phone number and almost the same name',
                $this->almostSameDay($p->birth_date, $d->birthDate) && $this->alike($p, $d) => 'Same name, and the birth date differs by one number',
                default => null,
            };

            if ($why !== null) {
                $doubles[] = ['id' => $p->id, 'number' => $p->file_number, 'name' => $p->name(), 'birthDate' => $p->birth_date, 'why' => $why, 'sure' => $sameId, 'unchecked' => $p->unchecked];
            }
        }

        return $doubles;
    }

    /** One wrong number, or day and month the other way round. */
    private function almostSameDay(string $a, string $b): bool
    {
        [$year, $month, $day] = explode('-', $a);

        return levenshtein($a, $b) === 1 || $b === "{$year}-{$day}-{$month}";
    }

    /** Catches typing mistakes, names in the wrong box and a second name that was left out. */
    private function alike(Patient $p, PatientDetails $d): bool
    {
        return self::namesAlike($p->name(), "{$d->firstName} {$d->lastName}");
    }

    public static function namesAlike(string $one, string $other): bool
    {
        $a = SearchMarks::words($one);
        $b = SearchMarks::words($other);
        [$few, $many] = count($a) <= count($b) ? [$a, $b] : [$b, $a];

        foreach ($few as $word) {
            $near = array_filter($many, fn (string $other): bool => levenshtein($word, $other) <= (strlen($word) > 4 ? 2 : 1));

            if ($near === []) {
                return false;
            }
        }

        return $few !== [];
    }

    /** @return array<string, mixed> As it stands in the table, with the marks for searching. */
    public function columns(PatientDetails $d): array
    {
        return [
            'first_name' => $d->firstName, 'last_name' => $d->lastName, 'birth_date' => $d->birthDate, 'sex' => $d->sex,
            'id_kind' => $d->idKind, 'id_number' => $d->idNumber, 'phone' => $d->phone, 'payer' => $d->payer, 'medical_aid' => $d->medicalAid,
            ...($d->messages === null ? [] : ['messages' => $d->messages]),
            'id_mark' => $d->idNumber === null ? null : $this->marks->of('id', $d->idNumber),
            'phone_mark' => $d->phone === null ? null : $this->marks->of('phone', $d->phone),
            'birth_mark' => $this->marks->of('birth', $d->birthDate),
            'name_marks' => self::textArray($this->marks->names($d->firstName, $d->lastName)),
        ];
    }

    /** @return array<string, mixed> */
    private function plain(Patient $p): array
    {
        return ['name' => $p->name(), 'birth date' => $p->birth_date, 'sex' => $p->sex, 'ID number' => $p->id_number, 'phone number' => $p->phone, 'payment' => [$p->payer, $p->medical_aid], 'answer about reminders' => $p->messages];
    }

    private function phoneMark(string $typed, string $country): ?string
    {
        try {
            return $this->marks->of('phone', (string) Phone::from($typed, $country));
        } catch (\InvalidArgumentException) {
            return null;
        }
    }

    /** Two desks that register the same person at the same second wait for each other. */
    private function oneAtATime(): void
    {
        DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ['patients:'.$this->context->requireCentreId()]);
    }

    /** @param  list<string>  $marks  Only letters a to f and numbers. */
    private static function textArray(array $marks): string
    {
        return '{'.implode(',', $marks).'}';
    }
}
