<?php

declare(strict_types=1);

namespace App\Care;

use App\Activity\ActivityLog;
use App\Booking\FormReader;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Diary\VisitState;
use App\Patients\Patient;
use App\Prices\Service;
use App\Queue\Place;
use Illuminate\Support\Carbon;

/** What the care team reads about a patient, for website and app. Each opening is in the log. */
final readonly class CareReport
{
    private const int MOST = 100;

    public function __construct(private CareBook $book, private WarningLevels $levels, private FormReader $forms, private ActivityLog $log) {}

    /** @return array<string, mixed> */
    public function page(Patient $patient, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $files = CareBook::files($patient);
        $all = VitalSigns::query()->with('person')->whereIn('patient_id', $files)->orderByDesc('taken_at')->orderByDesc('created_at')->orderByDesc('id')->limit(self::MOST)->get();
        $corrected = $all->whereNotNull('corrects_id')->keyBy('corrects_id');
        $visit = $this->book->visitNow($patient, $country);
        $place = $visit?->state === VisitState::Arrived ? Place::query()->where('visit_id', $visit->id)->first() : null;
        $age = (int) Carbon::parse($patient->birth_date)->age;
        $this->log->centreOnce($me, 'patient.care_read', ['person' => $patient->name()], $patient->id);

        return [
            'patient' => ['id' => $patient->id, 'name' => $patient->name(), 'number' => $patient->file_number, 'age' => $age, 'birthDate' => $patient->birth_date, 'unchecked' => $patient->unchecked, 'asksPregnancy' => WarningLevels::asksPregnancy($age, $patient->sex)],
            'visit' => $visit === null ? null : ['id' => $visit->id, 'state' => $visit->state->value, 'billed' => $visit->bill_id !== null],
            'told' => $visit === null ? null : $this->forms->read($visit, $me)['health'],
            'place' => $place === null ? null : ['id' => $place->id, 'number' => $place->number, 'urgency' => $place->urgency->key(), 'because' => $place->urgent_because],
            'sets' => array_values($all->map(fn (VitalSigns $v): array => [
                'id' => $v->id, 'at' => $v->taken_at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i'), 'by' => $v->person->name, 'values' => (object) $v->values, 'note' => $v->note,
                'points' => (object) ($v->signals['points'] ?? []), 'why' => $v->why, 'corrects' => $v->corrects_id, 'old' => $corrected->has($v->id), 'gone' => $v->values === [],
            ])->all()),
            'treatments' => $this->treatments($files, $country),
            'services' => Service::query()->where('offered', true)->orderBy('name')->get()->map(fn (Service $s): array => ['id' => $s->id, 'name' => $s->name])->all(),
            'levels' => ['on' => ($yes = $this->levels->approval()) !== null, 'test' => $yes['test'] ?? false, 'words' => $this->levels->levels['words'], 'fromAge' => $this->levels->levels['fromAge'], 'source' => $this->levels->levels['title']],
        ];
    }

    /** @param  list<string>  $files
     * @return list<array<string, mixed>>
     */
    private function treatments(array $files, Country $country): array
    {
        $all = Treatment::query()->with('person')->whereIn('patient_id', $files)->latest()->latest('id')->limit(self::MOST)->get();
        $undone = $all->whereNotNull('undoes_id')->keyBy('undoes_id');

        return array_values($all->whereNull('undoes_id')->map(fn (Treatment $t): array => [
            'id' => $t->id, 'at' => $t->created_at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i'), 'by' => $t->person->name, 'what' => $t->what, 'items' => $t->items,
            'undone' => $undone->has($t->id) ? "{$undone[$t->id]->what} ({$undone[$t->id]->person->name})" : null,
        ])->all());
    }
}
