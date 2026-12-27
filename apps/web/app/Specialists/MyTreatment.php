<?php

declare(strict_types=1);

namespace App\Specialists;

use App\Booking\CareLink;
use App\Booking\LinkedFiles;
use App\Care\CareBook;
use App\Centres\Centre;
use App\Collecting\CollectReport;
use App\Collecting\PickupDesk;
use App\Country\Country;
use App\Eyes\EyeBook;
use App\Eyes\EyeReport;
use App\Identity\Account;
use App\Lab\BenchReport;
use App\Lab\LabBook;
use App\Lab\LabReport;
use App\Patients\Patient;
use App\Plain\PlainDesk;
use App\Refusal;
use App\Teeth\DentalPlan;
use App\Teeth\ToothBook;
use App\Teeth\ToothReport;
use App\Therapy\TherapyBook;
use App\Therapy\TherapyPlan;
use App\Therapy\TherapyReport;
use App\Updates\Updates;
use Illuminate\Support\Carbon;

/** Plans with a price, glasses and exercises, for the account of a patient. Nothing of a child from 12 years on in the account of a parent. */
final readonly class MyTreatment
{
    public function __construct(private LinkedFiles $files, private Updates $updates, private SpecialistRules $rules, private ToothReport $teeth, private EyeReport $eyes, private TherapyReport $therapy, private LabReport $lab, private BenchReport $bench, private ToothBook $plans, private TherapyBook $exercises, private PlainDesk $letters) {}

    /** @return array<string, mixed> */
    public function page(Account $account): array
    {
        $country = Country::of(config()->string('platform.country'));
        $all = ['plans' => [], 'glasses' => [], 'therapy' => [], 'tests' => [], 'results' => [], 'visits' => []];

        foreach (CareLink::query()->with('person')->whereIn('person_id', $account->people()->select('id'))->oldest()->get() as $link) {
            if (! $link->seesAll()) {
                continue;
            }

            $this->files->inside($link, function (Centre $centre) use ($link, &$all): void {
                $patient = Patient::query()->find($link->patient_id);

                if ($patient === null) {
                    return;
                }

                $here = Country::of($centre->country);
                $this->updates->has(ToothBook::UPDATE, $centre) && array_push($all['plans'], ...$this->teeth->mine($link, $patient, $centre, $here));
                $this->updates->has(EyeBook::UPDATE, $centre) && array_push($all['glasses'], ...$this->eyes->mine($link, $patient, $centre, $here));
                $this->updates->has(LabBook::UPDATE, $centre) && array_push($all['tests'], ...$this->lab->mine($link, $patient, $centre, $here));
                array_push($all['visits'], ...app(CollectReport::class)->mine($link, $patient, $centre, $here));
                // With plain words they have an own page.
                $plain = $this->letters->on($centre);
                array_push($all['results'], ...array_map(fn (array $r): array => [...$r, 'plain' => $plain], $this->bench->mine($link, $patient, $centre, $here)));
                $this->updates->has(TherapyBook::UPDATE, $centre) && array_push($all['therapy'], ...$this->therapy->mine($link, $patient, $centre, $here));
            });
        }

        return ['today' => $country->today()->toDateString(), 'lateDays' => (int) $this->rules->therapy['lateDays'], 'emergency' => $country->emergency, ...$all];
    }

    public function answer(Account $account, string $link, string $plan, bool $yes, int $seen): void
    {
        $this->inside($account, $link, ToothBook::UPDATE, function (Centre $centre, CareLink $link) use ($plan, $yes, $seen): void {
            $found = DentalPlan::query()->where(['patient_id' => $link->patient_id, 'in_app' => true])->findOrFail($plan);
            $self = $link->person->relation === 'self';
            // The person of the account is the patient, or the parent of a young child.
            $this->plans->answer($found, $yes, ['by' => $self ? 'patient' : 'parent', 'who' => $self ? $link->person->first_name : "The account of {$link->person->first_name}", 'way' => 'app', 'because' => ''], $seen, Country::of($centre->country), null);
        });
    }

    /** @param  array{exercise: string, day: string, state: string, pain: ?int, note: string, key: string, at: Carbon}  $tick */
    public function tick(Account $account, string $link, string $plan, array $tick): void
    {
        $this->inside($account, $link, TherapyBook::UPDATE, function (Centre $centre, CareLink $link) use ($plan, $tick): void {
            $found = TherapyPlan::query()->where('patient_id', $link->patient_id)->findOrFail($plan);
            $this->exercises->tick($found, $tick['exercise'], $tick['day'], $tick['state'], $tick['pain'], $tick['note'], $tick['key'], $tick['at'], Country::of($centre->country));
        });
    }

    /** Another time for the visit, please. */
    public function wish(Account $account, string $link, string $pickup, string $words): void
    {
        $this->inside($account, $link, PickupDesk::UPDATE, function (Centre $centre, CareLink $link) use ($pickup, $words): void {
            app(PickupDesk::class)->wish($pickup, CareBook::files(Patient::query()->findOrFail($link->patient_id)), $words);
        });
    }

    /** @param  callable(Centre, CareLink): void  $work */
    private function inside(Account $account, string $linkId, string $update, callable $work): void
    {
        $link = CareLink::mine($account, $linkId);
        abort_unless($link->seesAll(), 404);
        $this->files->inside($link, function (Centre $centre) use ($link, $update, $work): bool {
            $this->updates->has($update, $centre) || throw new Refusal('Your centre does not have this now. Please call them.');
            $work($centre, $link);

            return true;
        }) ?? throw new Refusal('This centre is closed now.');
    }
}
