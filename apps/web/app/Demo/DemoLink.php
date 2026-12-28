<?php

declare(strict_types=1);

namespace App\Demo;

use App\Bills\Bill;
use App\Bills\BillDraft;
use App\Bills\BillMaker;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Claims\Claim;
use App\Claims\ClaimDesk;
use App\Claims\ClaimLink;
use App\Claims\ClaimRules;
use App\Claims\LinkCall;
use App\Claims\LinkJob;
use App\Connections\CentreConnection;
use App\Country\Country;
use App\Identity\Phone;
use App\Patients\Patient;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Prices\Payer;
use App\Prices\PriceList;
use App\Prices\Service;
use App\Updates\Update;
use App\Updates\Updates;
use Illuminate\Support\Facades\DB;

/** The link to the medical aids, with the switch that lives in our own program. Goes on top of DemoClaims. Nothing leaves, and everything is made up. */
final readonly class DemoLink
{
    public function __construct(private Updates $updates, private PatientBook $patients, private BillMaker $bills, private ClaimDesk $desk, private ClaimLink $link, private ClaimRules $rules) {}

    public function fill(Centre $centre, StaffMember $owner, Country $country): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");
        $row = Update::query()->firstOrNew(['key' => ClaimLink::UPDATE], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        $this->updates->forget();
        CentreConnection::create(['kind' => 'claims', 'service' => 'test', 'keys' => ['word' => 'yes'], 'test_ok' => true, 'tested_at' => now()]);
        /** @var array<string, Claim> $claims */
        $claims = [];

        // The last number of the membership decides what the test switch answers.
        foreach ([['Nandi', 'Sithole', '1988-03-14', 'female', 'Demo Scheme Blue', 7], ['Pieter', 'Swart', '1966-08-02', 'male', 'Demo Scheme Red', 5], ['Aisha', 'Khan', '1995-11-20', 'female', 'Demo Scheme Gold', 6], ['Themba', 'Zwane', '1972-05-09', 'male', 'Demo Scheme White', 9]] as $i => [$first, $last, $born, $sex, $scheme, $end]) {
            $p = $this->patients->register(new PatientDetails($first, $last, $born, $sex, 'none', null, Phone::demo('080'.$i), 'medical_aid', ['scheme' => $scheme, 'plan' => '', 'member' => '6300010'.$end, 'dependant' => '01'], null), [], 40, $owner);
            $this->desk->member($p, "{$last} ".$first[0]);
            $this->desk->agree($p, true, 'paper', $centre, $owner);
            $claims[$first] = $this->ready($p, $centre, $country, $owner);
        }

        // One went out this morning, and nobody ever answered.
        $lost = $claims['Themba'];
        $this->desk->leaves($lost->id, $owner);
        $job = new LinkJob(['kind' => 'send', 'patient_id' => $lost->patient_id, 'claim_id' => $lost->id, 'state' => 'lost', 'why' => 'tap', 'tries' => 6, 'next_at' => now(), 'note' => 'The service did not answer.', 'asked_by' => $owner->id, 'done_at' => now()]);
        $job->setAttribute('created_at', now()->subHours(7));
        $job->save();
        // The days before: enough for the chart.
        $old = LinkJob::create(['kind' => 'ask', 'patient_id' => $claims['Nandi']->patient_id, 'state' => 'done', 'why' => 'booked', 'tries' => 1, 'next_at' => now()->subDays(13), 'done_at' => now()->subDays(13)]);

        foreach ([6, 9, 7, 11, 8, 3, 0, 10, 12, 9, 13, 10, 4] as $day => $many) {
            foreach (range(1, max(1, $many)) as $i) {
                $many === 0 || (new LinkCall)->forceFill(['job_id' => $old->id, 'what' => $i % 3 === 0 ? 'send' : 'ask', 'result' => $i % 8 === 5 ? 'silent' : ($i % 7 === 0 ? 'no' : 'yes'), 'ms' => 700 + 260 * ($i % 9), 'created_at' => now()->subDays(13 - $day)->startOfDay()->addHours(7 + $i % 9)])->save();
            }
        }

        $this->link->look($centre);
    }

    private function ready(Patient $patient, Centre $centre, Country $country, StaffMember $owner): Claim
    {
        $what = Service::query()->where('name', 'Doctor visit')->firstOrFail();
        $cents = PriceList::load()->on($country->today()->toDateString(), $what->id, Payer::MedicalAid) ?? 0;
        $bill = $this->bills->make(new BillDraft($patient->id, Payer::MedicalAid->value, $owner->id, [['service' => $what->id, 'quantity' => 1]], '', '', '', $cents, (string) str()->uuid()), $centre, $owner);
        $claim = Claim::query()->where('bill_id', $bill instanceof Bill ? $bill->id : '')->sole();
        $this->desk->confirm($claim->id, [['code' => 'QX1.0', 'words' => 'Demo: cough, dry']], $owner);
        $this->desk->ready($claim->id, array_keys(array_filter($this->rules->problems, fn (array $p): bool => ! $p['stop'])), $centre, $owner);

        return $claim->refresh();
    }
}
