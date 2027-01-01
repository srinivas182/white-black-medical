<?php

declare(strict_types=1);

namespace App\Notes;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Booking\FormReader;
use App\Care\CareBook;
use App\Care\StoryLines;
use App\Care\WarningLevels;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Diary\Visit;
use App\Diary\VisitState;
use App\FirstHour\ArrivalPages;
use App\FollowUps\StoryOrders;
use App\NoteHelp\HelpReport;
use App\Patients\Patient;
use App\Queue\Place;
use App\Scripts\ScriptReport;
use App\Talks\TalkReport;
use App\Trips\TripReport;
use App\Updates\Updates;
use App\WardEase\NextPerson;
use App\Wards\AllergyWords;
use App\Wards\RoundDesk;
use App\Wards\RoundPages;
use App\Wards\Stay;
use Illuminate\Support\Carbon;

/**
 * Everything this centre knows about the care of one patient, on one page. Runs inside the centre.
 *
 * @phpstan-import-type Entry from StoryLines
 */
final readonly class PatientStory
{
    public const int MOST = 200;

    public function __construct(private StoryLines $lines, private NoteReport $notes, private CareBook $care, private FormReader $forms, private WarningLevels $levels, private ActivityLog $log, private ScriptReport $scripts, private HelpReport $help, private StoryOrders $orders) {}

    /** @return array<string, mixed> */
    public function page(Patient $patient, Centre $centre, string $name, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $visit = $this->care->visitNow($patient, $country);
        $place = $visit?->state === VisitState::Arrived ? Place::query()->where('visit_id', $visit->id)->first() : null;
        $next = Visit::query()->with(['person', 'service'])->where(['patient_id' => $patient->id, 'state' => VisitState::Booked])->where('starts_at', '>', now())->orderBy('starts_at')->first();
        $draft = NoteDraft::query()->where(['patient_id' => $patient->id, 'written_by' => $me->id])->first();
        $this->log->centreOnce($me, 'note.read', ['person' => $patient->name()], $patient->id);

        return [
            'patient' => ['id' => $patient->id, 'name' => $patient->name(), 'number' => $patient->file_number, 'age' => (int) Carbon::parse($patient->birth_date)->age, 'birthDate' => $patient->birth_date, 'unchecked' => $patient->unchecked],
            'today' => $country->today()->toDateString(),
            'visit' => $visit === null ? null : ['id' => $visit->id, 'state' => $visit->state->value],
            'next' => $next === null ? null : ['at' => $this->lines->here($next->starts_at, $centre), 'what' => $next->service->name, 'who' => $next->person->name],
            'told' => $visit === null ? null : $this->forms->read($visit, $me)['health'],
            // Also from a form for a visit that comes, and from old prescriptions: whoever reads the story may give something today.
            'allergies' => $me->may(Ability::ReadVisitForms) ? AllergyWords::ofFile($patient->id, $country) : [],
            'urgent' => $place === null || $place->urgency->key() === 'normal' ? null : ['urgency' => $place->urgency->key(), 'because' => $place->urgent_because],
            'levels' => ['on' => ($yes = $this->levels->approval()) !== null, 'test' => $yes['test'] ?? false, 'words' => $this->levels->levels['words']],
            'draft' => $draft === null ? null : ['body' => (object) $draft->body, 'at' => $this->lines->here($draft->updated_at, $centre)],
            'closedFirst' => in_array('counsellor-psychologist-or-social-worker', $me->roles, true),
            ...$this->help->onStory($patient, $centre, $me),
            ...$this->orders->onStory($patient, $centre, $me),
            // This person lies here now: the way back to the round. Null: no round here.
            'round' => $me->may(Ability::SeeRound) && app(RoundDesk::class)->on($centre) ? Stay::query()->where('patient_id', $patient->id)->whereIn('state', ['asked', 'in'])->value('id') : null,
            'nextRound' => $this->nextRound($patient, $centre, $me),
            'entries' => $this->entries($patient, $centre, $name, $me),
        ];
    }

    /** @return ?array{id: string, name: string, place: ?string, left: int} The note of today is signed: whom the doctor sees next on the round */
    private function nextRound(Patient $patient, Centre $centre, StaffMember $me): ?array
    {
        if (! $me->may(Ability::RoundWards) || ! app(RoundDesk::class)->on($centre) || ! app(Updates::class)->has(NextPerson::UPDATE, $centre)) {
            return null;
        }

        $stay = Stay::query()->where(['patient_id' => $patient->id, 'state' => 'in'])->value('id');

        return is_string($stay) ? app(RoundPages::class)->next($stay, $centre, $me) : null;
    }

    /** @return list<Entry> */
    private function entries(Patient $patient, Centre $centre, string $name, StaffMember $me): array
    {
        $files = CareBook::files($patient);
        $visits = Visit::query()->with(['person', 'service'])->whereIn('patient_id', $files)->whereIn('state', [VisitState::Done, VisitState::Missed])->orderByDesc('starts_at')->limit(self::MOST)->get()->toBase()
            ->map(fn (Visit $v): array => $this->lines->entry($v->id, 'visit', $this->lines->here($v->starts_at, $centre), $v->state === VisitState::Missed ? "{$v->service->name}, not there" : $v->service->name, by: $v->person->name, centre: $name));

        return [...array_values($visits->all()), ...$this->lines->care($files, $centre, $name, self::MOST, signs: true), ...$this->scripts->entries($files, $centre, $name), ...app(TalkReport::class)->entries($files, $centre, $name), ...app(TripReport::class)->entries($files, $centre, $name), ...app(ArrivalPages::class)->entries($files, $centre, $name), ...$this->orders->entries($files, $centre, $name, self::MOST, $me), ...$this->notes->forTeam($patient, $centre, $name, $me)];
    }
}
