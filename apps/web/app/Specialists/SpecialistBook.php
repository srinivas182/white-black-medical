<?php

declare(strict_types=1);

namespace App\Specialists;

use App\Activity\ActivityLog;
use App\Booking\CareLink;
use App\Care\CareBook;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Diary\Visit;
use App\Messages\Messenger;
use App\Patients\Patient;
use App\Refusal;
use Illuminate\Support\Carbon;

/** What teeth, eyes and therapy have in common: the history nobody can change, the patient on the page, and messages. */
final readonly class SpecialistBook
{
    public const array AREAS = ['teeth', 'eyes', 'therapy'];

    public function __construct(private ActivityLog $log, private Messenger $messenger) {}

    /** The log says that somebody worked there, never what: the desk can read it. */
    public function wrote(string $area, Patient $patient, string $words, ?StaffMember $me): void
    {
        SpecialistLine::create(['patient_id' => $patient->id, 'area' => $area, 'words' => $words, 'actor' => $me === null ? 'The patient, in the app' : $me->name]);
        $this->log->centre($me, "{$area}.wrote", ['person' => $patient->name()], 'The patient', $patient->id);
    }

    public function read(string $area, Patient $patient, StaffMember $me): void
    {
        $this->log->centreOnce($me, "{$area}.read", ['person' => $patient->name()], $patient->id);
    }

    /** @return list<array{id: int, words: string, by: string, at: string}> */
    public function lines(string $area, Patient $patient, Country $country): array
    {
        return array_values(SpecialistLine::query()->whereIn('patient_id', CareBook::files($patient))->where('area', $area)->orderByDesc('id')->limit(60)->get()
            ->map(fn (SpecialistLine $l): array => ['id' => $l->id, 'words' => $l->words, 'by' => $l->actor, 'at' => $l->created_at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i')])->all());
    }

    /** @return array{id: string, name: string, number: int, age: int, birthDate: string, phone: ?string, payer: string, inApp: bool} */
    public function who(Patient $p): array
    {
        return ['id' => $p->id, 'name' => $p->name(), 'number' => $p->file_number, 'age' => (int) Carbon::parse($p->birth_date)->age, 'birthDate' => $p->birth_date, 'phone' => $p->phone, 'payer' => $p->payer, 'inApp' => $this->sees($p)];
    }

    /** Is there an account that may see what the centre writes about this patient? */
    public function sees(Patient $patient): bool
    {
        return CareLink::query()->with('person')->where(['patient_id' => $patient->id, 'sees_all' => true])->get()->contains(fn (CareLink $l): bool => $l->seesAll());
    }

    /** @param  array<string, string>  $values */
    public function tell(Patient $patient, string $text, array $values): bool
    {
        try {
            $this->messenger->toPatient($text, $values, $patient);

            return true;
        } catch (Refusal) {
            // No phone number, or no messages wanted.
            return false;
        }
    }

    /**
     * @param  list<string>  $patients
     * @return array<string, string> Next booked day per patient
     */
    public function booked(array $patients, Country $country): array
    {
        $days = [];

        foreach (Visit::query()->whereIn('patient_id', $patients)->where('state', 'booked')->where('starts_at', '>', now())->orderByDesc('starts_at')->get(['id', 'centre_id', 'patient_id', 'starts_at']) as $v) {
            $days[$v->patient_id] = $v->starts_at->copy()->setTimezone($country->timezone)->toDateString();
        }

        return $days;
    }

    /**
     * The last six months, this one last.
     *
     * @return array<string, string> 2027-06 => Jun
     */
    public static function months(Country $country): array
    {
        $first = $country->today()->startOfMonth()->subMonths(5);
        $months = [];

        for ($i = 0; $i < 6; $i++) {
            $month = $first->copy()->addMonths($i);
            $months[$month->format('Y-m')] = $month->format('M');
        }

        return $months;
    }

    /**
     * @param  iterable<string>  $a  Days
     * @param  iterable<string>  $b  Days
     * @return array{labels: list<string>, a: list<int>, b: list<int>}
     */
    public static function perMonth(iterable $a, iterable $b, Country $country): array
    {
        $months = self::months($country);
        $count = fn (iterable $days): array => array_values(array_replace(array_fill_keys(array_keys($months), 0), array_intersect_key(collect($days)->countBy(fn (string $d): string => substr($d, 0, 7))->all(), $months)));

        return ['labels' => array_values($months), 'a' => $count($a), 'b' => $count($b)];
    }
}
