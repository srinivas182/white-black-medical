<?php

declare(strict_types=1);

namespace App\Service;

use App\Buying\BuyDesk;
use App\Buying\OrderRules;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Delivery\CrewMember;
use App\Delivery\CrewSteps;
use App\Delivery\DoorCode;
use App\Delivery\Proofs;
use App\Delivery\SafetyList;
use App\Look\Looks;
use App\Machines\CentreMachine;
use App\Machines\MachineBook;
use App\Machines\MachineRules;
use App\Prices\Money;
use App\Refusal;
use App\Safety\NoticeDesk;
use App\Shop\Vendor;
use App\Shop\VendorMember;
use App\Tenancy\CentreContext;
use App\Updates\Updates;
use Illuminate\Support\Carbon;

/**
 * Work on a machine: asked, a price or free, a technician, and a signed report. The money goes from the centre to the
 * vendor, never through us. A machine that is not safe is closed for everybody in the same second.
 */
final readonly class ServiceDesk
{
    /** For vendors: work after the sale, loans, goods that come back, quotes, and more roles. */
    public const string UPDATE = 'after-sale';

    public const array ROLES = [VendorMember::ADMIN, VendorMember::STAFF, VendorMember::RETURNS];

    public function __construct(private MachineRules $rules, private OrderRules $days, private WorkTalk $talk, private SafetyList $list, private CrewSteps $steps, private Proofs $proofs, private MachineBook $machines, private BuyDesk $buying, private CentreContext $context, private Looks $looks, private Updates $updates) {}

    public function helps(?Vendor $vendor): bool
    {
        return $vendor !== null && $vendor->stage === 'active' && $this->updates->has(self::UPDATE, $vendor);
    }

    /** @param  array{address: string, person: string, phone: string, note: string}  $door */
    public function ask(CentreMachine $machine, string $kind, string $words, array $door, bool $stop, Centre $centre, StaffMember $by): ServiceJob
    {
        $machine = CentreMachine::query()->lockForUpdate()->findOrFail($machine->id);
        $vendor = $machine->vendor_id === null ? null : Vendor::query()->find($machine->vendor_id);

        if ($vendor === null || ! $this->helps($vendor)) {
            throw new Refusal('Nobody of the store looks after this machine. Call the person who does, and write the visit down here.');
        }

        if ($machine->stage === 'gone' || ServiceJob::query()->where('machine_id', $machine->id)->whereNotIn('stage', ServiceJob::ENDED)->exists()) {
            throw new Refusal('Somebody has asked for this machine already.');
        }

        $stop && $this->machines->out($machine, 'broken', $words, $by);
        $country = Country::of($vendor->country);
        $job = ServiceJob::create([
            'for_centre_id' => $centre->id, 'centre_name' => $this->looks->of($centre)->name(), 'vendor_id' => $vendor->id, 'machine_id' => $machine->id, 'asked_by' => $by->id, 'kind' => $kind, 'product' => $machine->name, 'sent_serial' => $machine->serial ?: null,
            'branch_id' => $vendor->branches()->where('open', true)->get()->first(fn ($b): bool => $b->servesAddress($door['address']))?->id,
            'radiation' => $machine->radiation, 'keeps_data' => $machine->keeps_data, 'warranty_until' => $machine->warranty_until, 'asked_words' => $words, 'door' => $door, 'answer_by' => $this->days->workdayEnd($this->rules->number('answerDays'), $country),
        ])->refresh();
        $this->machines->line($machine, 'asked', mb_substr("{$this->rules->title('kinds', $kind)} {$job->number}, {$vendor->name}: {$words}", 0, 500), $by->name, $job->id);
        $this->say($job, $by, 'work.asked');
        $this->toVendor($job, WorkNews::WorkAsked);

        return $job;
    }

    /** Zero: it is free. After a look in the workshop the price can change, and the centre says yes again. */
    public function price(ServiceJob $job, int $cents, string $words, VendorMember $by): void
    {
        $job = $this->fresh($job, ['asked', 'priced', 'unsafe', 'away']);
        $country = Country::of($job->vendor->country);
        $job->update([
            'stage' => $cents === 0 ? ($job->away_at === null ? 'agreed' : 'away') : 'priced', 'price_cents' => $cents, 'price_words' => $words ?: null, 'reason' => null,
            'vat_cents' => $job->vendor->vat_number === null || $cents === 0 ? null : Money::vatInside($cents, $country->vatRateOn($country->today()->toDateString())), 'price_until' => $cents === 0 ? null : $country->today()->addDays($this->rules->number('priceDays'))->toDateString(),
        ]);
        $this->say($job, $by, $cents === 0 ? 'work.free' : 'work.priced', $cents === 0 ? [] : ['total' => Money::text($cents, $country->sign)]);
        $this->toCentre($job, $cents === 0 ? WorkNews::WorkFree : WorkNews::WorkPriced);
    }

    public function refuse(ServiceJob $job, string $reason, VendorMember $by): void
    {
        $job = $this->fresh($job, ['asked', 'priced', 'agreed', 'planned', 'unsafe']);
        $job->away_at === null || throw new Refusal('The machine is with you. Bring it back first.');
        $this->loansEnd($job);
        $job->update(['stage' => 'refused', 'reason' => $reason, 'code' => null, 'ended_at' => now()]);
        $this->say($job, $by, 'work.refused', ['why' => $reason]);
        $this->toCentre($job, WorkNews::WorkRefused);
    }

    /** The same limit as for buying. The yes counts for exactly the price on the screen. */
    public function yes(ServiceJob $job, int $expected, StaffMember $by): void
    {
        $job = $this->fresh($job, ['priced']);

        if ($job->price_cents !== $expected) {
            throw new Refusal('The price has changed. Look at it again before you say yes.');
        }

        if ($job->price_until !== null && $job->price_until < Country::of($job->vendor->country)->today()->toDateString()) {
            throw new Refusal('This price has ended. Ask the vendor for a new one.');
        }

        if (! $this->buying->mayApprove($by, $expected)) {
            throw new Refusal('This is above your limit. The owner has to say yes.');
        }

        $job->update(['stage' => $job->away_at === null ? 'agreed' : 'away', 'answered_by' => $by->id]);
        $this->say($job, $by, 'work.yes', ['total' => Money::text($expected)]);
        $this->toVendor($job, WorkNews::PriceYes);
    }

    public function no(ServiceJob $job, string $reason, StaffMember $by): void
    {
        $job = $this->fresh($job, ['priced']);
        // It is still in the workshop: the vendor has to bring it home.
        $away = $job->away_at !== null;
        $away || $this->loansEnd($job);
        $job->update(['stage' => $away ? 'away' : 'cancelled', 'reason' => $reason, 'price_cents' => null, 'vat_cents' => null, 'price_until' => null, 'ended_at' => $away ? null : now()]);
        $this->say($job, $by, 'work.no', ['why' => $reason]);
        $this->toVendor($job, WorkNews::PriceNo);
    }

    public function cancel(ServiceJob $job, StaffMember $by): void
    {
        $job = $this->fresh($job, ['asked', 'priced', 'agreed', 'planned', 'unsafe']);
        $job->away_at === null || throw new Refusal('Your machine is in the workshop. It has to come home first.');
        $this->loansEnd($job);
        $job->update(['stage' => 'cancelled', 'code' => null, 'ended_at' => now()]);
        $this->say($job, $by, 'work.cancelled');
        $this->toVendor($job, WorkNews::WorkStopped);
    }

    public function plan(ServiceJob $job, CrewMember $to, string $day, VendorMember $by): void
    {
        $job = $this->fresh($job, ['agreed', 'planned', 'unsafe', 'away']);

        if ($to->vendor_id !== $job->vendor_id || $to->status === 'stopped' || ! $to->does(CrewMember::TECHNICIAN) || ($by->branch_id !== null && $to->branch_id !== $by->branch_id)) {
            throw new Refusal('Choose a technician of yours.');
        }

        // A new code for each visit.
        $job->update(['technician_id' => $to->id, 'branch_id' => $to->branch_id, 'day' => $day, 'stage' => 'planned', 'code' => DoorCode::make(), 'code_tries' => 0]);
        $this->say($job, $by, 'work.planned', ['day' => Carbon::parse($day)->format('j M Y')]);
        $this->toCentre($job, WorkNews::WorkPlanned);
    }

    /**
     * What the technician found: safe and done, not safe, or it goes to the workshop.
     *
     * @param  array{key: string, at: ?string, late: bool, serial: string, checks: array<string, string>, reading: string, words: string, next_on: ?string, name: string, code: string, away: bool, erased: bool, clean: bool}  $said
     */
    public function finish(ServiceJob $job, array $said, bool $rightCode, ?string $jpg, CrewMember $me): void
    {
        $job = ServiceJob::query()->with('vendor')->where('technician_id', $me->id)->lockForUpdate()->findOrFail($job->id);
        $at = $this->steps->time($said['at'], $job->created_at);

        if (! $this->steps->first($said['key'], $me, 'service', $job->id, $at, ['late' => $said['late'], 'code' => $rightCode, 'away' => $said['away'], 'clean' => $said['clean'], ...$said['checks']])) {
            return;
        }

        $job->stage === 'planned' || throw new Refusal('This one is finished already.');
        $said['words'] === '' && throw new Refusal('Say what you found and what you did.');

        if ($said['away']) {
            $this->away($job, $said, $at, $rightCode, $jpg, $me);

            return;
        }

        ['serial' => $serial, 'checks' => $checks, 'unsafe' => $unsafe, 'problems' => $problems] = $this->list->read($job->radiation, $job->sent_serial, $said);
        $said['code'] !== '' && ! $rightCode && $problems[] = 'The code was wrong. The centre has to sign';
        $job->update([
            'stage' => $unsafe ? 'unsafe' : 'done', 'serial' => $serial, 'checks' => $checks, 'reading' => $said['reading'] ?: null, 'words' => $said['words'], 'next_on' => $unsafe ? null : $said['next_on'], 'worker' => $me->name, 'ended_at' => $at, 'away_at' => null, 'photo' => $jpg !== null,
            'signer' => $unsafe ? null : $said['name'], 'proof' => $unsafe ? null : ($rightCode ? 'code' : 'wait'), 'signed_at' => $rightCode && ! $unsafe ? $at : null, 'problem' => $problems === [] ? null : mb_substr(implode('. ', $problems), 0, 300), 'code' => null,
        ]);
        $this->context->run($job->for_centre_id, fn () => $this->machines->fromJob($job));
        $this->say($job, $me, $unsafe ? 'work.unsafe' : 'work.done');
        $unsafe ? $this->toCentre($job, WorkNews::WorkUnsafe) : ($rightCode || $this->toCentre($job, WorkNews::WorkDone));
        ($unsafe || $problems !== []) && $this->toVendor($job, WorkNews::WorkNeedsYou);
        $jpg === null || $this->proofs->keepAt(self::photo($job), $jpg);
    }

    /** The centre looked at it itself. */
    public function sign(ServiceJob $job, StaffMember $by): void
    {
        $job = $this->fresh($job, ['done']);
        $job->isSigned() && throw new Refusal('Somebody has signed already.');
        $job->update(['proof' => 'centre', 'signer' => $by->name, 'signed_at' => now(), 'problem' => null]);
        $this->say($job, $by, 'work.signed');
    }

    /** The same machine was repaired by the same vendor a short time ago. Then the law can give a new one or the money. */
    public function wasRepaired(ServiceJob $job): bool
    {
        return $job->kind === 'repair' && ServiceJob::query()->where(['machine_id' => $job->machine_id, 'vendor_id' => $job->vendor_id, 'kind' => 'repair', 'stage' => 'done'])->where('number', '<', $job->number)->where('ended_at', '>=', $job->created_at->copy()->subMonthsNoOverflow($this->rules->number('repairMonths')))->exists();
    }

    public static function photo(ServiceJob $job): string
    {
        return "service/{$job->id}";
    }

    /** @param  array{serial: string, words: string, erased: bool, clean: bool, name: string, late: bool, ...}  $said */
    private function away(ServiceJob $job, array $said, Carbon $at, bool $rightCode, ?string $jpg, CrewMember $me): void
    {
        $job->radiation && throw new Refusal('A machine with X-rays does not travel like this. Moving it needs forms and a new test. Call your manager.');
        trim($said['serial']) === '' && throw new Refusal('Type the serial number that stands on the machine.');
        $said['name'] === '' && throw new Refusal('Type who gave it to you.');
        $job->keeps_data && ! $said['erased'] && throw new Refusal('Names or pictures of patients are inside. Let the centre delete them first. If that is impossible, leave the machine there and call your manager.');
        // Blood on a machine is a danger for everybody in the workshop.
        $said['clean'] || throw new Refusal('Let the centre clean it first. Nobody carries a machine with blood or dirt on it.');
        $jpg === null && ! $said['late'] && throw new Refusal('Take a photo of the machine before it leaves.');
        $wrong = $job->sent_serial !== null && NoticeDesk::plain($said['serial']) !== NoticeDesk::plain($job->sent_serial);
        $wrong && ! $said['late'] && throw new Refusal("We expect number {$job->sent_serial}. Look at the plate again.");
        $job->update(['stage' => 'away', 'away_at' => $at, 'serial' => trim($said['serial']), 'words' => $said['words'], 'erased' => $job->keeps_data ? true : null, 'worker' => $me->name, 'signer' => $said['name'], 'proof' => $rightCode ? 'code' : 'wait', 'photo' => $jpg !== null, 'code' => null, 'problem' => $wrong ? "The machine has number {$said['serial']}, but it should be {$job->sent_serial}" : null]);
        $this->context->run($job->for_centre_id, fn () => $this->machines->fromJob($job));
        $this->say($job, $me, 'work.away');
        $this->toCentre($job, WorkNews::WorkAway);
        $wrong && $this->toVendor($job, WorkNews::WorkNeedsYou);
        $jpg === null || $this->proofs->keepAt(self::photo($job), $jpg);
    }

    /** A loan that nobody has carried yet ends with the work. One that stands in the centre has to go home first. */
    private function loansEnd(ServiceJob $job): void
    {
        $job->loans()->where('stage', 'out')->exists() && throw new Refusal('A loan machine is still in the centre. It has to go back first.');

        foreach ($job->loans()->whereIn('stage', ['offered', 'agreed'])->lockForUpdate()->get() as $loan) {
            $loan->update(['stage' => 'cancelled', 'code' => null]);
            $loan->machine->update(['stage' => 'home']);
        }
    }

    /** @param  array<string, string>  $details */
    private function say(ServiceJob $job, StaffMember|VendorMember|CrewMember|null $by, string $action, array $details = []): void
    {
        $this->talk->step($job->for_centre_id, $job->centre_name, $job->vendor, $by, $action, ['number' => (string) $job->number, 'machine' => $job->product, ...$details]);
    }

    private function toCentre(ServiceJob $job, WorkNews $news): void
    {
        $this->talk->toCentre($job->for_centre_id, $job->centre_name, [$job->asked_by, $job->answered_by], $news, $job->number, route('centre.machine', $job->machine_id));
    }

    public function toVendor(ServiceJob $job, WorkNews $news): void
    {
        $this->talk->toVendor($job->vendor, self::ROLES, $news, $job->number, $job->branch_id);
    }

    /** @param  list<string>  $stages */
    private function fresh(ServiceJob $job, array $stages): ServiceJob
    {
        $job = ServiceJob::query()->with('vendor')->lockForUpdate()->findOrFail($job->id);

        return in_array($job->stage, $stages, true) ? $job : throw new Refusal('This has moved on. Look at it again.');
    }
}
