<?php

declare(strict_types=1);

namespace App\Quality;

use App\Centres\StaffMember;
use App\Patients\Patient;
use App\Refusal;
use App\Safety\Incident;
use App\Safety\IncidentLine;
use Illuminate\Support\Facades\DB;

/** Tells the whole team what changed, and why. Never who. */
final readonly class LessonDesk
{
    public function __construct(private QualityRules $rules) {}

    /** @param  list<string>  $causes */
    public function why(Incident $incident, array $causes, StaffMember $me): void
    {
        DB::transaction(function () use ($incident, $causes, $me): void {
            $now = Incident::query()->lockForUpdate()->findOrFail($incident->id);
            $now->stage === 'closed' && throw new Refusal('This one is closed. Open it again first.');
            $causes = array_values(array_intersect(array_keys($this->rules->causes()), $causes));

            if ($now->causes === $causes) {
                return;
            }

            $now->update(['causes' => $causes, 'stage' => 'working']);
            IncidentLine::create(['incident_id' => $now->id, 'staff_member_id' => $me->id, 'text' => 'Why it could happen: '.implode('; ', array_map(fn (string $c): string => $this->rules->causes()[$c], $causes))]);
        });
    }

    public function tell(?Incident $incident, string $title, string $words, string $key, StaffMember $me): Lesson
    {
        return DB::transaction(function () use ($incident, $title, $words, $key, $me): Lesson {
            $first = Lesson::query()->where('key', $key)->first();

            if ($first !== null) {
                return $first;
            }

            $this->noNames("{$title} {$words}", $incident);

            if ($incident !== null) {
                Incident::query()->lockForUpdate()->findOrFail($incident->id);
                Lesson::query()->where('incident_id', $incident->id)->whereNull('gone_at')->exists() && throw new Refusal('The team was told about this one already. Take that lesson back first.');
                IncidentLine::create(['incident_id' => $incident->id, 'staff_member_id' => $me->id, 'text' => "Told the team: {$title}"]);
            }

            $lesson = Lesson::create(['incident_id' => $incident?->id, 'title' => $title, 'words' => $words, 'made_by' => $me->id, 'key' => $key]);
            LessonRead::create(['lesson_id' => $lesson->id, 'staff_member_id' => $me->id]);

            return $lesson;
        });
    }

    public function read(string $id, StaffMember $me): void
    {
        $lesson = Lesson::query()->whereNull('gone_at')->findOrFail($id);
        LessonRead::query()->insertOrIgnore(['id' => (string) str()->uuid7(), 'centre_id' => $lesson->getAttribute('centre_id'), 'lesson_id' => $lesson->id, 'staff_member_id' => $me->id, 'created_at' => now()]);
    }

    public function takeBack(string $id): void
    {
        Lesson::query()->whereNull('gone_at')->findOrFail($id)->update(['gone_at' => now()]);
    }

    /** We know the names of the team and of this patient. Of others we cannot know, so a person ticks that there are none. */
    private function noNames(string $text, ?Incident $incident): void
    {
        $patient = $incident?->patient_id === null ? null : Patient::query()->find($incident->patient_id);
        $names = [...StaffMember::query()->pluck('name')->all(), ...($patient === null ? [] : [$patient->last_name, $patient->name()])];

        foreach ($names as $name) {
            $name = trim((string) preg_replace('/^(Dr|Prof|Sr|Sister|Mr|Mrs|Ms)\.? /i', '', (string) $name));

            if (mb_strlen($name) > 2 && preg_match('/(?<!\pL)'.preg_quote($name, '/').'(?!\pL)/iu', $text) === 1) {
                throw new Refusal("The name {$name} stands in it. Write it without names: what happened, not who.");
            }
        }
    }
}
