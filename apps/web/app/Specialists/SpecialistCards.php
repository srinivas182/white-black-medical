<?php

declare(strict_types=1);

namespace App\Specialists;

use App\Access\Ability;
use App\Births\BirthBook;
use App\Births\BirthReport;
use App\Care\CareBook;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Collecting\CollectReport;
use App\Counsel\CounselBook;
use App\Counsel\CounselReport;
use App\Country\Country;
use App\Eyes\EyeBook;
use App\Eyes\EyeTest;
use App\Eyes\GlassesScript;
use App\Imaging\ImageBook;
use App\Imaging\ImageReport;
use App\Lab\LabBook;
use App\Lab\LabReport;
use App\Patients\Patient;
use App\Rounds\RoundBook;
use App\Rounds\RoundReport;
use App\Teeth\DentalPlan;
use App\Teeth\ToothBook;
use App\Therapy\TherapyBook;
use App\Therapy\TherapyPlan;
use App\Updates\Updates;
use Illuminate\Support\Carbon;

/** One card each in the file of a patient, for everybody who may read notes. */
final readonly class SpecialistCards
{
    public function __construct(private Updates $updates, private ToothBook $teeth, private LabReport $lab) {}

    /** @return list<array{key: string, title: string, words: string, path: string}> */
    public function of(Patient $patient, Centre $centre, StaffMember $me): array
    {
        $files = CareBook::files($patient);
        $today = Country::of($centre->country)->today()->toDateString();
        $day = fn (string $d): string => Carbon::parse($d)->format('j M Y');
        $cards = [];

        if ($this->updates->has(ToothBook::UPDATE, $centre)) {
            $problems = count(array_filter($this->teeth->now($patient), fn (array $t): bool => in_array('problem', array_column($t, 'look'), true)));
            $open = DentalPlan::query()->whereIn('patient_id', $files)->where('state', 'yes')->withCount(['items' => fn ($q) => $q->where('state', 'open')])->get()->sum('items_count');
            $cards[] = ['key' => 'teeth', 'title' => 'Teeth', 'words' => $problems.($problems === 1 ? ' tooth needs' : ' teeth need')." something. {$open} open in a plan", 'path' => "/centre/teeth/patients/{$patient->id}"];
        }

        if ($this->updates->has(EyeBook::UPDATE, $centre)) {
            $test = EyeTest::query()->whereIn('patient_id', $files)->max('tested_on');
            $script = GlassesScript::query()->whereIn('patient_id', $files)->whereNull('stopped_at')->where('ends_on', '>=', $today)->max('ends_on');
            $cards[] = ['key' => 'eyes', 'title' => 'Eyes', 'words' => $test === null ? 'No test here yet' : "Tested on {$day($test)}.".($script === null ? ' No good prescription' : " Prescription until {$day($script)}"), 'path' => "/centre/eyes/patients/{$patient->id}"];
        }

        if ($this->updates->has(TherapyBook::UPDATE, $centre)) {
            $on = TherapyPlan::query()->whereIn('patient_id', $files)->where('state', 'on')->latest()->get();
            $first = $on->first();
            $cards[] = ['key' => 'therapy', 'title' => 'Therapy', 'words' => $first === null ? 'No plan now' : "Goal: {$first->about['goal']}", 'path' => $on->count() === 1 && $first !== null ? "/centre/therapy/{$first->id}" : "/centre/therapy/new/{$patient->id}"];
        }

        if ($this->updates->has(LabBook::UPDATE, $centre)) {
            $cards[] = $this->lab->card($patient);
        }

        if ($me->may(Ability::SeeImages) && $this->updates->has(ImageBook::UPDATE, $centre) && app(ImageReport::class)->isUsed()) {
            $cards[] = app(ImageReport::class)->card($patient);
        }

        $more = [
            $this->updates->has(CounselBook::UPDATE, $centre) ? app(CounselReport::class)->card($patient, $centre, $me) : null,
            $this->updates->has(BirthBook::UPDATE, $centre) ? app(BirthReport::class)->card($patient, $me) : null,
            app(CollectReport::class)->card($patient, $centre, $me),
            $this->updates->has(RoundBook::UPDATE, $centre) ? app(RoundReport::class)->card($patient, $me) : null,
        ];

        return [...$cards, ...array_values(array_filter($more))];
    }
}
