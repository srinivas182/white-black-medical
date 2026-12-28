<?php

declare(strict_types=1);

namespace App\Demo;

use App\Bills\Bill;
use App\Bills\BillDraft;
use App\Bills\BillMaker;
use App\Bills\CashDesk;
use App\Bills\PayWay;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Claims\Claim;
use App\Claims\ClaimAnswer;
use App\Claims\ClaimAnswers;
use App\Claims\ClaimDesk;
use App\Claims\ClaimRules;
use App\Country\Country;
use App\Identity\Phone;
use App\OwnPart\OwnMoney;
use App\Patients\Patient;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Prices\Payer;
use App\Prices\PriceList;
use App\Prices\Service;
use App\Updates\Update;
use App\Updates\Updates;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** 20 finished claims to send with one tap, and answers of the last weeks. Goes on top of DemoLink. People, codes and reasons are made up. */
final readonly class DemoAnswers
{
    /** The last number of the membership decides what the test switch answers. */
    private const array PEOPLE = [['Lerato', 'Nkosi', 0], ['Johan', 'Botha', 7], ['Fatima', 'Ebrahim', 2], ['Kagiso', 'Modise', 3], ['Sarah', 'Adams', 8], ['Vusi', 'Khumalo', 0], ['Elna', 'du Preez', 7], ['Rajesh', 'Pillay', 0], ['Zanele', 'Mthembu', 5], ['Peter', 'Jacobs', 0], ['Nomvula', 'Radebe', 3], ['Hendrik', 'Smit', 0], ['Ayesha', 'Patel', 2], ['Tumi', 'Moloi', 0], ['Craig', 'Williams', 7], ['Busisiwe', 'Ngcobo', 0], ['Dawid', 'Kruger', 8], ['Lindiwe', 'Shabalala', 0], ['Naeem', 'Davids', 7], ['Refilwe', 'Tau', 0]];

    /** Invented too: numbers about what a real medical aid pays would be a lie. */
    private const array SCHEMES = ['Demo Scheme Blue', 'Demo Scheme Green', 'Demo Scheme Red', 'Demo Scheme Gold', 'Demo Scheme White'];

    public function __construct(private Updates $updates, private PatientBook $patients, private BillMaker $bills, private ClaimDesk $desk, private CashDesk $cash, private ClaimRules $rules) {}

    public function fill(Centre $centre, StaffMember $owner, Country $country): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");

        foreach ([ClaimAnswers::UPDATE, OwnMoney::UPDATE] as $key) {
            $row = Update::query()->firstOrNew(['key' => $key], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
            in_array($centre->id, $row->first, true) || $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        }

        $this->updates->forget();
        $known = [];

        foreach (self::PEOPLE as $i => [$first, $last, $end]) {
            $p = $this->patients->register(new PatientDetails($first, $last, (1955 + 2 * $i).'-0'.(1 + $i % 9).'-1'.($i % 9), $i % 2 === 0 ? 'female' : 'male', 'none', null, Phone::demo('06'.str_pad((string) $i, 2, '0', STR_PAD_LEFT)), 'medical_aid', ['scheme' => self::SCHEMES[$i % 5], 'plan' => '', 'member' => (string) (710_000 + $i).$end, 'dependant' => '0'.($i % 2)], null), [], 40, $owner);
            $this->desk->member($p, "{$last} ".$first[0]);
            $this->desk->agree($p, true, 'paper', $centre, $owner);
            $this->desk->ready($this->claim($p, $i % 3 === 0 ? ['Doctor visit', 'Blood sugar test'] : ['Doctor visit'], $centre, $country, $owner)->id, array_keys(array_filter($this->rules->problems, fn (array $x): bool => ! $x['stop'])), $centre, $owner);
            $known[] = $p;
        }

        $reasons = ['less' => [['D1', 'DEMO: We pay less for this service than you ask.'], ['D2', 'DEMO: The money of this year is used up.']], 'none' => [['D3', 'DEMO: This service is not in the plan of the member.'], ['', 'DEMO: The number of the member is not known.']]];

        // The weeks before. What was not paid by the medical aid, the patient has paid.
        foreach ([3, 4, 3, 5, 4, 5, 4] as $week => $many) {
            foreach (range(1, $many) as $i) {
                $on = $country->today()->startOfWeek()->subWeeks(7 - $week)->addDays($i % 5);
                $this->past($known[($week * 5 + $i) % 20], ['paid', 'less', 'paid', 'none', 'paid'][($week + $i) % 5], $reasons, $on->copy()->subDays(6 + $i), $on, true, $centre, $country, $owner);
            }
        }

        // To do now: money to look for, a rest to decide, a last day that comes close, and one medical aid that is late.
        $today = $country->today();
        $this->past($known[1], 'less', $reasons, $today->copy()->subDays(8), $today->copy()->subDay(), false, $centre, $country, $owner);
        $this->past($known[9], 'paid', $reasons, $today->copy()->subDays(10), $today->copy()->subDay(), false, $centre, $country, $owner);
        $this->past($known[2], 'none', $reasons, $today->copy()->subDays(70), $today->copy()->subDays(58), false, $centre, $country, $owner);
        $this->claim($known[5], ['Doctor visit'], $centre, $country, $owner)->forceFill(['day' => $today->copy()->subDays(38)->toDateString(), 'state' => 'given', 'given' => ['way' => 'site', 'on' => $today->copy()->subDays(37)->toDateString(), 'reference' => 'WEB 2210', 'by' => $owner->name]])->save();
        $this->claim($known[7], ['Follow-up visit'], $centre, $country, $owner)->forceFill(['until' => $today->copy()->addDays(9)->toDateString(), 'day' => $today->copy()->subDays(111)->toDateString()])->save();
    }

    /** @param  array<string, list<array{string, string}>>  $reasons */
    private function past(Patient $p, string $kind, array $reasons, \DateTimeInterface $sent, \DateTimeInterface $on, bool $over, Centre $centre, Country $country, StaffMember $owner): void
    {
        $claim = $this->claim($p, ['Doctor visit'], $centre, $country, $owner);
        $bill = $claim->bill->load('lines');
        $asked = $bill->total_cents;
        $cents = ['paid' => $asked, 'less' => intdiv($asked * 4, 5), 'none' => 0][$kind];
        [$code, $words] = $kind === 'paid' ? ['', ''] : $reasons[$kind][$sent->format('j') % 2];
        $answer = new ClaimAnswer(['claim_id' => $claim->id, 'key' => (string) str()->uuid(), 'way' => 'link', 'kind' => $kind, 'day' => $on->format('Y-m-d'), 'until' => $kind === 'paid' ? null : Carbon::instance($on)->addDays($this->rules->fixDays)->toDateString(), 'cents' => $cents, 'body' => ['reference' => 'DEMO '.random_int(1000, 9999), 'words' => '', 'lines' => [['name' => $bill->lines[0]->name, 'asked' => $asked, 'cents' => $cents, 'code' => $code, 'words' => $words]]]]);

        if ($over) {
            $payment = $cents === 0 ? null : $this->cash->receive($bill, PayWay::MedicalAid, $cents, (string) str()->uuid(), $country, $owner);
            $cents === $asked || $this->cash->receive($bill, PayWay::Card, $asked - $cents, (string) str()->uuid(), $country, $owner);
            $answer->fill(['confirmed_by' => $owner->id, 'confirmed_at' => Carbon::instance($on)->addDays(3), 'payment_id' => $payment?->id]);
        }

        $answer->save();
        $claim->forceFill(['day' => $sent->format('Y-m-d'), 'state' => 'given', 'given' => ['way' => 'link', 'on' => $sent->format('Y-m-d'), 'reference' => 'DEMO', 'by' => $owner->name], 'answer_id' => $answer->id, 'answer_kind' => $kind])->save();
    }

    /** @param  list<string>  $names */
    public function claim(Patient $patient, array $names, Centre $centre, Country $country, StaffMember $owner): Claim
    {
        $prices = PriceList::load();
        $services = Service::query()->whereIn('name', $names)->get();
        $cents = (int) $services->sum(fn (Service $s): int => $prices->on($country->today()->toDateString(), $s->id, Payer::MedicalAid) ?? 0);
        $bill = $this->bills->make(new BillDraft($patient->id, Payer::MedicalAid->value, $owner->id, array_values($services->map(fn (Service $s): array => ['service' => $s->id, 'quantity' => 1])->all()), '', '', '', $cents, (string) str()->uuid()), $centre, $owner);
        $claim = Claim::query()->where('bill_id', $bill instanceof Bill ? $bill->id : '')->sole();
        $this->desk->confirm($claim->id, [['code' => 'QX1.0', 'words' => 'Demo: cough, dry']], $owner);

        return $claim->refresh();
    }
}
