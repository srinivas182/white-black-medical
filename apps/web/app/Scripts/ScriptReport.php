<?php

declare(strict_types=1);

namespace App\Scripts;

use App\Activity\ActivityLog;
use App\Bills\BillSettings;
use App\Booking\FormReader;
use App\Care\CareBook;
use App\Care\StoryLines;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Patients\Patient;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Prescriptions in the shapes of the screens. Runs inside the centre.
 *
 * @phpstan-import-type Entry from StoryLines
 */
final readonly class ScriptReport
{
    private const int DAYS = 30;

    private const int WEEKS = 8;

    private const int MOST = 200;

    public function __construct(private ScriptRules $rules, private ScriptDesk $desk, private ScriptWarnings $warnings, private FormReader $forms, private CareBook $care, private StoryLines $lines, private ActivityLog $log) {}

    /** @return array<string, mixed> The empty form, with what we know already */
    public function form(Patient $patient, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $visit = $this->care->visitNow($patient, $country);
        $told = $visit === null ? null : $this->forms->read($visit, $me)['health'];
        $before = Prescription::query()->whereIn('patient_id', CareBook::files($patient))->orderByDesc('number')->limit(5)->get();
        $last = $before->first()?->read();
        $prescriber = Prescriber::of($me->id)?->details;
        $old = [];

        foreach ($before as $script) {
            foreach ($this->again($script) as $i) {
                $old[mb_strtolower("{$i['name']}|{$i['strength']}")] ??= [...$i, 'day' => $script->day];
            }
        }

        return [
            'patient' => ['id' => $patient->id, 'name' => $patient->name(), 'age' => (int) Carbon::parse($patient->birth_date)->age, 'birthDate' => $patient->birth_date, 'idNumber' => $patient->id_number, 'unchecked' => $patient->unchecked],
            'address' => $last['patient']['address'] ?? '', 'told' => $told['allergies'] ?? $last['allergies'] ?? '', 'takes' => $told['medicines'] ?? '',
            'prescriber' => $prescriber === null ? null : ['name' => $me->name, ...$prescriber], 'registrationEnds' => $this->desk->registrationEnds($me), 'centre' => ['address' => BillSettings::current()->address],
            'before' => array_slice(array_values($old), 0, 8), 'signer' => $this->desk->signer(), 'checker' => $this->warnings->checker(),
        ];
    }

    /** @return list<array{name: string, strength: string, form: string, quantity: string, how: string, schedule: string, repeats: string, every: string}> The medicines of an old one, for the form of a new one */
    public function again(Prescription $script): array
    {
        $keys = array_flip(array_map(fn (string $k): string => $this->rules->form($k)['title'], array_combine($this->rules->keys('forms'), $this->rules->keys('forms'))));

        return array_map(fn (array $i): array => ['name' => $i['name'], 'strength' => $i['strength'], 'form' => (string) ($keys[$i['form']] ?? 'other'), 'quantity' => (string) $i['quantity'], 'how' => $i['how'], 'schedule' => $i['schedule'], 'repeats' => (string) ($i['times'] - 1), 'every' => (string) ($i['every'] ?? '')], $script->read()['items']);
    }

    /** @return array<string, mixed> */
    public function page(Centre $centre, ?string $patientId = null): array
    {
        $country = Country::of($centre->country);
        $today = $country->today();
        $all = Prescription::query()->with(['patient', 'person', 'given'])->when($patientId, fn ($q) => $q->where('patient_id', $patientId))->orderByDesc('number')->limit(self::MOST)->get();
        $waiting = ScriptQuestion::query()->with(['prescription.patient', 'prescription.person'])->whereNull('answered_at')->oldest()->oldest('id')->limit(50)->get();
        $asks = $waiting->countBy('prescription_id');
        $day = $today->toDateString();
        $month = $all->where('day', '>=', $today->copy()->subDays(self::DAYS)->toDateString());
        $states = $month->countBy(fn (Prescription $p): string => $p->state($day));

        return [
            'scripts' => array_values($all->map(fn (Prescription $p): array => $this->line($p, $day, $asks->get($p->id, 0)))->all()), 'more' => $all->count() === self::MOST,
            'numbers' => ['month' => $month->count(), 'open' => $states->get('open', 0), 'collected' => $month->isEmpty() ? null : (int) round(100 * ($states->get('part', 0) + $states->get('given', 0)) / $month->count()), 'asks' => $waiting->count()],
            'states' => $states, 'weeks' => $this->weeks($today),
            'questions' => array_values($waiting->map(fn (ScriptQuestion $q): array => [...$this->question($q, $country, collect()), 'script' => $q->prescription_id, 'number' => $q->prescription->number, 'patient' => $q->prescription->patient->name(), 'by' => $q->prescription->person->name])->all()),
        ];
    }

    /** Questions of pharmacies that nobody has answered, for the menu. */
    public function waiting(): int
    {
        return ScriptQuestion::query()->whereNull('answered_at')->count();
    }

    /** @return array<string, mixed> */
    public function file(Prescription $script, Centre $centre, ?StaffMember $me = null): array
    {
        $me === null || $this->log->centreOnce($me, 'script.read', ['person' => $script->patient->name()], $script->patient_id);
        $country = Country::of($centre->country);
        $doc = $script->read();
        $questions = ScriptQuestion::query()->where('prescription_id', $script->id)->oldest()->oldest('id')->get();
        $names = StaffMember::query()->whereKey($questions->pluck('answered_by')->filter())->pluck('name', 'id');
        $given = $script->given->groupBy('item');

        return [
            'id' => $script->id, 'number' => $script->number, 'day' => $script->day, 'state' => $script->state($country->today()->toDateString()), 'code' => $script->code, 'signed' => $script->signed, 'present' => $script->present_until,
            'seal' => $script->seal === null ? null : [...Seal::look($script->document, $script->seal, Carbon::parse($script->seal['at'])->getTimestamp()), 'at' => $this->lines->here(Carbon::parse($script->seal['at']), $centre), 'accreditation' => $script->seal['accreditation']],
            'prescriber' => $doc['prescriber'], 'patient' => array_diff_key($doc['patient'], ['birthDate' => 0]),
            'items' => array_map(function (array $i, int $n) use ($given, $centre): array {
                /** @var Collection<int, Dispensing> $mine */
                $mine = $given->get($n, collect());

                return [...$i, 'every' => $i['every'] ?? null, 'left' => self::left($i, $mine), 'given' => array_values($mine->map(fn (Dispensing $d): array => ['id' => $d->id, 'at' => $this->lines->here($d->created_at, $centre), ...$d->details, 'amount' => "{$d->details['amount']} {$i['unit']}", 'note' => $d->details['note'] ?: null])->all())];
            }, $doc['items'], array_keys($doc['items'])),
            'allergies' => $doc['allergies'], 'reasons' => $doc['reasons'],
            'stopped' => $script->stopped_at === null ? null : ['why' => $this->rules->stop((string) $script->stopped_because), 'at' => $this->lines->here($script->stopped_at, $centre)],
            'questions' => array_values($questions->map(fn (ScriptQuestion $q): array => $this->question($q, $country, $names))->all()),
        ];
    }

    /**
     * @param  array{quantity: int, times: int, ...}  $item
     * @param  iterable<Dispensing>  $given
     */
    public static function left(array $item, iterable $given): int
    {
        $gone = 0;

        foreach ($given as $d) {
            $gone += (int) $d->details['amount'];
        }

        return max(0, $item['quantity'] * $item['times'] - $gone);
    }

    /**
     * Lines for a story: for the team, the patient and a doctor with a yes. Never with the code.
     *
     * @param  list<string>  $files
     * @return list<Entry>
     */
    public function entries(array $files, Centre $centre, string $name): array
    {
        $today = Country::of($centre->country)->today()->toDateString();

        return array_values(Prescription::query()->with(['person', 'given'])->whereIn('patient_id', $files)->orderByDesc('number')->limit(self::MOST)->get()->toBase()->map(function (Prescription $p) use ($centre, $name, $today): array {
            $words = implode('. ', array_map(fn (array $i): string => trim("{$i['name']} {$i['strength']}").": {$i['how']}", $p->read()['items']));

            return $this->lines->entry($p->id, 'script', $this->lines->here($p->created_at, $centre), 'Prescription', text: $words, by: $p->person->name, centre: $name, ended: $p->state($today) === 'stopped' ? $p->stopped_at?->toDateString() : null);
        })->all());
    }

    /** @return array<string, mixed> */
    private function line(Prescription $p, string $today, int $asks): array
    {
        return ['id' => $p->id, 'number' => $p->number, 'day' => $p->day, 'what' => implode(', ', array_column($p->read()['items'], 'name')), 'state' => $p->state($today), 'signed' => $p->signed, 'patient' => $p->patient->name(), 'patientId' => $p->patient_id, 'by' => $p->person->name, 'present' => $p->present_until, 'asks' => $asks];
    }

    /**
     * @param  Collection<array-key, mixed>  $names
     * @return array<string, mixed>
     */
    private function question(ScriptQuestion $q, Country $country, Collection $names): array
    {
        return ['id' => $q->id, ...$q->details, 'at' => $q->created_at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i'), 'answer' => $q->answer, 'answeredBy' => $q->answered_by === null ? null : (string) $names->get($q->answered_by, '')];
    }

    /** @return array{labels: list<string>, written: list<int>} */
    private function weeks(Carbon $today): array
    {
        $monday = $today->copy()->startOfWeek();
        $days = Prescription::query()->where('day', '>=', $monday->copy()->subWeeks(self::WEEKS - 1)->toDateString())->pluck('day');
        [$labels, $written] = [[], []];

        for ($i = self::WEEKS - 1; $i >= 0; $i--) {
            [$from, $to] = [$monday->copy()->subWeeks($i)->toDateString(), $monday->copy()->subWeeks($i - 1)->toDateString()];
            $labels[] = Carbon::parse($from)->format('j M');
            $written[] = $days->filter(fn (mixed $d): bool => (string) $d >= $from && (string) $d < $to)->count();
        }

        return ['labels' => $labels, 'written' => $written];
    }
}
