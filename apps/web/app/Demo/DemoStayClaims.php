<?php

declare(strict_types=1);

namespace App\Demo;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Claims\Claim;
use App\Claims\ClaimAnswers;
use App\Claims\ClaimDesk;
use App\Claims\ClaimNumbers;
use App\Claims\ClaimRules;
use App\Country\Country;
use App\Patients\Patient;
use App\Proof\ProofDesk;
use App\Shelf\ShelfStock;
use App\StayClaims\StayClaimDesk;
use App\StayClaims\StayCode;
use App\StayFinal\FinalDesk;
use App\StayFinal\Found;
use App\StayFinal\StayFinal;
use App\Theatre\TheatreCase;
use App\Theatre\TheatreLine;
use App\Theatre\TheatreRules;
use App\TheatreStock\TheatreStockDesk;
use App\Updates\Update;
use App\Updates\Updates;
use App\Wards\AdmissionDesk;
use App\Wards\Stay;
use App\Wards\StayItem;
use App\Wards\StayList;
use App\WardStock\CupboardDesk;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Claims of whole stays. After DemoClaims, DemoStayFinal and DemoTheatreStock. Every name, code, batch and answer is made up. */
final readonly class DemoStayClaims
{
    public function __construct(private Updates $updates, private DemoStayFinal $stays, private DemoTheatreStock $goods, private AdmissionDesk $admissions, private FinalDesk $finals, private Found $found, private ClaimDesk $claims, private StayClaimDesk $desk, private ClaimAnswers $answers, private ClaimRules $rules, private ClaimNumbers $numbers, private TheatreStockDesk $theatre, private TheatreRules $words) {}

    public function fill(Centre $centre, StaffMember $owner, Country $country): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");

        foreach ([ClaimDesk::UPDATE, ClaimAnswers::UPDATE, ProofDesk::UPDATE, StayClaimDesk::UPDATE, CupboardDesk::UPDATE] as $key) {
            $row = Update::query()->firstOrNew(['key' => $key], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
            $row->state === 'done' || in_array($centre->id, $row->first, true) || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        }

        $this->updates->forget();
        $people = StaffMember::query()->get();
        [$surgeon, $clerk, $case] = [$people->firstOrFail('name', 'Dr Palesa Moloi'), $people->firstOrFail('name', 'Nomsa Zulu'), $people->firstWhere('name', 'Carl Case') ?? $owner];
        $typed = $this->numbers->typed();
        $this->numbers->save([...$typed, 'people' => [...$typed['people'], $surgeon->id => ['practice' => '7654322', 'registration' => 'MP 0000002']]]);

        foreach (StayItem::query()->orderBy('name')->get() as $i => $item) {
            // One without a code, so the page has something to say.
            $item->name === 'Syringe, one piece' || StayCode::create(['item_id' => $item->id, 'code' => 'DEMOS'.($i + 1), 'made_by' => $owner->id]);
        }

        // Longer than the yes, and nobody answers for the codes yet.
        $this->one(['Farai', 'Moyo', '1971-09-14', 'male'], 5, 2, 'DEMO-Y1', true, $surgeon, $case, $clerk, $centre, $country, $owner);
        // An emergency without a yes. The note of the operation is not signed.
        $second = $this->one(['Maria', 'Santos', '1988-12-02', 'female'], 3, null, '', false, $surgeon, $case, $clerk, $centre, $country, $owner);
        $this->desk->doctor($second->id, $surgeon->id, $case);
        // Sent, and not all of it is paid.
        $third = $this->sent($this->one(['Elise', 'Kruger', '1959-04-21', 'female'], 6, 0, 'DEMO-Y3', true, $surgeon, $case, $clerk, $centre, $country, $owner), $surgeon, $case, $clerk, $centre, $country);
        $parts = $third->bill->lines->map(fn ($l): array => ['cents' => $l->name === 'Material for an operation' ? intdiv($l->amount_cents, 2) : $l->amount_cents, 'code' => $l->name === 'Material for an operation' ? 'D7' : '', 'words' => $l->name === 'Material for an operation' ? 'DEMO: Send the batch numbers of what stays in the body.' : ''])->all();
        $this->answers->byHand($third->id, ['number' => (string) $third->bill->number, 'needs' => false, 'day' => $country->today()->toDateString(), 'reference' => 'DEMO 7001', 'words' => 'DEMO: One line is paid in part.', 'lines' => array_values($parts)], (string) str()->uuid(), $centre, $clerk);
        // Sent, without an answer.
        $this->sent($this->one(['Sipho', 'Dube', '1994-06-30', 'male'], 4, 0, 'DEMO-Y4', true, $surgeon, $case, $clerk, $centre, $country, $owner), $surgeon, $case, $clerk, $centre, $country);
    }

    /**
     * @param  array{string, string, string, string}  $who
     * @param  ?int  $over  The stay was so many days longer than the yes. Null: there is no yes
     */
    private function one(array $who, int $nights, ?int $over, string $number, bool $signed, StaffMember $surgeon, StaffMember $case, StaffMember $clerk, Centre $centre, Country $country, StaffMember $owner): Claim
    {
        $stay = $this->stays->stay($who[0], $who[1], $who[2], $who[3], [['Ward A', $nights * 24 + 30, 60], ['Ward B', 60, 30]], '', $owner);
        $patient = Patient::query()->findOrFail($stay->patient_id);
        $patient->update(['payer' => 'medical_aid', 'medical_aid' => ['scheme' => 'Demo Scheme Blue', 'plan' => '', 'member' => (string) (53_000_000 + $patient->file_number), 'dependant' => '01']]);
        $this->claims->member($patient, "{$who[1]} {$who[0][0]}");
        $this->claims->agree($patient, true, 'paper', $centre, $owner);
        $left = now()->subHours(30)->setTimezone($country->timezone);

        if ($over !== null) {
            $this->admissions->permission($this->admissions->open(null, $stay->id)->id, ['state' => 'yes', 'number' => $number, 'until' => $left->copy()->subDays($over)->toDateString(), 'days' => null, 'who' => 'Made-up name', 'words' => null, 'place' => null], (string) str()->uuid(), $case);
        }

        $this->operation($stay, $signed, $over === 2, $surgeon, $centre, $country);
        $found = $this->found->of($stay, $centre, $country);
        $lines = array_map(fn (string $id, int $n): array => ['item' => $id, 'count' => $n, 'why' => ''], array_keys($found['counts']), $found['counts']);
        $left = array_fill_keys(array_column($found['holes'], 'key'), 'Made-up example: we do not charge it');
        $this->finals->write($stay->id, ['list' => StayList::query()->whereNull('scheme')->where('state', 'agreed')->orderBy('starts_on')->firstOrFail()->id, 'lines' => $lines, 'left' => $left, 'words' => null, 'key' => (string) str()->uuid()], $centre, $case);
        $bill = $this->finals->close($stay->id, StayFinal::query()->where('stay_id', $stay->id)->whereNull('off_at')->sole()->id, '', $centre, $clerk);

        return Claim::query()->where('bill_id', $bill->id)->sole();
    }

    /** On the second day of the stay, with a plate and screws, and sometimes a nail that a vendor brought. */
    private function operation(Stay $stay, bool $signed, bool $brought, StaffMember $surgeon, Centre $centre, Country $country): void
    {
        [$before, $then] = [Carbon::getTestNow(), Carbon::parse($stay->in_at)->addHours(20)];
        Carbon::setTestNow($then);
        $case = TheatreCase::create(['key' => (string) str()->uuid(), 'patient_id' => $stay->patient_id, 'what' => 'Example: operation at the leg', 'side' => 'left', 'day' => $country->today()->toDateString(), 'surgeon_id' => $surgeon->id, 'made_by' => $surgeon->id, 'closed_at' => $signed ? now() : null]);
        $lies = fn (string $batch): string => ShelfStock::query()->where('batch', $batch)->firstOrFail()->id;
        $this->goods->write($case, ['way' => 'stays', 'stock' => $lies('PL-70'), 'serial' => 'EX'.(5000 + $stay->number), 'place' => 'Example: at the bone'], $centre, $surgeon);
        $this->goods->write($case, ['way' => 'stays', 'stock' => $lies('SC-15'), 'amount' => 4, 'place' => 'Example: holds the plate'], $centre, $surgeon);
        $brought && $this->goods->write($case, ['way' => 'stays', 'name' => 'Example: long nail', 'batch' => 'LN-9', 'ends' => $then->copy()->addYear()->toDateString(), 'brought' => 'Demo Bones', 'serial' => 'LN90', 'place' => 'Example: in the leg', 'scanned' => false], $centre, $surgeon);

        foreach (['room' => 110, 'cut' => 80, 'close' => 30, 'out' => 10] as $moment => $ago) {
            $this->theatre->time($case->id, $moment, now()->subMinutes($ago)->setTimezone($country->timezone)->format('Y-m-d H:i'), (string) str()->uuid(), $centre, $surgeon);
        }

        $signed && TheatreLine::create(['case_id' => $case->id, 'key' => (string) str()->uuid(), 'kind' => 'signed', 'version' => 1, 'body' => ['side' => 'left', 'differs' => '', 'fields' => array_map(fn (array $f): string => $f['must'] ? 'Made-up example.' : '', $this->words->note)], 'staff_id' => $surgeon->id, 'happened_at' => now()]);
        Carbon::setTestNow($before);
    }

    private function sent(Claim $claim, StaffMember $surgeon, StaffMember $case, StaffMember $clerk, Centre $centre, Country $country): Claim
    {
        $this->desk->doctor($claim->id, $surgeon->id, $case);
        $this->claims->confirm($claim->id, [['code' => 'SX1.0', 'words' => 'Demo: broken wrist'], ['code' => 'WX1.0', 'words' => 'Demo: fall from a ladder']], $surgeon);
        $this->claims->ready($claim->id, array_keys(array_filter($this->rules->problems, fn (array $p): bool => ! $p['stop'])), $centre, $clerk);
        $this->claims->given($claim->id, 'site', $country->today()->toDateString(), 'WEB '.(9000 + $claim->bill->number), $centre, $clerk);

        return $claim->refresh()->load('bill.lines');
    }
}
