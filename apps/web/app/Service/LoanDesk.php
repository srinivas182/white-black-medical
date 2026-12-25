<?php

declare(strict_types=1);

namespace App\Service;

use App\Buying\BuyDesk;
use App\Centres\StaffMember;
use App\Delivery\CrewMember;
use App\Delivery\CrewSteps;
use App\Delivery\DoorCode;
use App\Delivery\Proofs;
use App\Machines\MachineBook;
use App\Machines\MachineRules;
use App\Refusal;
use App\Safety\NoticeDesk;
use App\Shop\Branch;
use App\Shop\VendorMember;
use App\Tenancy\CentreContext;
use Illuminate\Support\Carbon;

/** A machine of the vendor stands in while the own one is repaired. Which one, in which state, and until when: both sides see the same. */
final readonly class LoanDesk
{
    private const array OPEN = ['offered', 'agreed', 'out'];

    public function __construct(private MachineRules $rules, private WorkTalk $talk, private CrewSteps $steps, private Proofs $proofs, private MachineBook $machines, private BuyDesk $buying, private CentreContext $context) {}

    /** @param  array{name: string, serial: string, value_cents: int, good_until: string, keeps_data: bool, stage?: string}  $facts */
    public function save(?LoanMachine $machine, Branch $branch, array $facts, VendorMember $by): LoanMachine
    {
        $plain = NoticeDesk::plain($facts['serial']);
        LoanMachine::query()->where(['vendor_id' => $branch->vendor_id, 'serial_plain' => $plain])->when($machine, fn ($q, LoanMachine $m) => $q->whereKeyNot($m->id))->exists() && throw new Refusal('A loan machine with this number stands in your list already.');

        if ($machine === null) {
            return LoanMachine::create([...$facts, 'vendor_id' => $branch->vendor_id, 'branch_id' => $branch->id, 'serial_plain' => $plain]);
        }

        $machine = LoanMachine::query()->lockForUpdate()->findOrFail($machine->id);
        $busy = $machine->loans()->whereIn('stage', self::OPEN)->exists();
        $busy && ($plain !== $machine->serial_plain || ($facts['stage'] ?? $machine->stage) !== $machine->stage) && throw new Refusal('This machine is lent now. Wait until it is back.');
        $machine->update([...$facts, 'branch_id' => $branch->id, 'serial_plain' => $plain]);

        return $machine;
    }

    public function offer(ServiceJob $job, LoanMachine $machine, string $due, VendorMember $by): Loan
    {
        $job = ServiceJob::query()->with('vendor')->lockForUpdate()->findOrFail($job->id);
        $machine = LoanMachine::query()->lockForUpdate()->findOrFail($machine->id);

        if (in_array($job->stage, ServiceJob::ENDED, true) || $job->loans()->whereIn('stage', self::OPEN)->exists()) {
            throw new Refusal('This work has a loan machine already, or it is over.');
        }

        // Moving one needs a licence and a test for the new place.
        ($job->radiation || $machine->radiation) && throw new Refusal('Machines with X-rays cannot be lent here. Each place needs its own licence and a test first.');
        $machine->stage === 'home' || throw new Refusal('This machine is not at home now. Choose another one.');
        $machine->good_until < $due && throw new Refusal('Its own service is due before that day. Do the service first, or choose an earlier day.');
        $loan = Loan::create(['loan_machine_id' => $machine->id, 'service_job_id' => $job->id, 'vendor_id' => $job->vendor_id, 'branch_id' => $machine->branch_id, 'for_centre_id' => $job->for_centre_id, 'value_cents' => $machine->value_cents, 'terms' => $this->rules->loanTerms(), 'due_on' => $due])->refresh();
        $machine->update(['stage' => 'away']);
        $this->say($loan, $by, 'loan.offered');
        $this->toCentre($loan, WorkNews::LoanOffered);

        return $loan;
    }

    /** Saying yes can cost up to the value, so the limit for buying counts. */
    public function yes(Loan $loan, StaffMember $by): void
    {
        $loan = $this->fresh($loan, ['offered']);
        $this->buying->mayApprove($by, $loan->value_cents) || throw new Refusal('The value is above your limit. The owner has to say yes.');
        $loan->update(['stage' => 'agreed', 'agreed_by' => $by->id, 'agreed_at' => now()]);
        $this->say($loan, $by, 'loan.yes');
        $this->toVendor($loan, WorkNews::LoanYes);
    }

    public function no(Loan $loan, StaffMember|VendorMember $by): void
    {
        $loan = $this->fresh($loan, ['offered', 'agreed']);
        $loan->update(['stage' => $by instanceof StaffMember ? 'no' : 'cancelled', 'code' => null]);
        LoanMachine::query()->whereKey($loan->loan_machine_id)->update(['stage' => 'home']);
        $this->say($loan, $by, 'loan.no');
        $by instanceof StaffMember && $this->toVendor($loan, WorkNews::LoanNo);
    }

    /** Who brings it, or who fetches it. */
    public function plan(Loan $loan, CrewMember $to, string $day, VendorMember $by): void
    {
        $loan = $this->fresh($loan, ['agreed', 'out']);

        if ($to->vendor_id !== $loan->vendor_id || $to->status === 'stopped' || ! ($to->does(CrewMember::DRIVER) || $to->does(CrewMember::TECHNICIAN)) || ($by->branch_id !== null && $to->branch_id !== $by->branch_id)) {
            throw new Refusal('Choose a driver or a technician of yours.');
        }

        $loan->update(['crew_id' => $to->id, 'day' => $day, 'code' => DoorCode::make(), 'code_tries' => 0]);
        $this->say($loan, $by, 'loan.planned', ['day' => Carbon::parse($day)->format('j M Y')]);
        $this->toCentre($loan, WorkNews::LoanPlanned);
    }

    public function longer(Loan $loan, string $due, VendorMember $by): void
    {
        $loan = $this->fresh($loan, ['agreed', 'out']);
        $due > $loan->due_on || throw new Refusal('Choose a later day than now.');
        $loan->machine->good_until < $due && throw new Refusal('Its own service is due before that day. Bring another one.');
        $loan->update(['due_on' => $due, 'told' => []]);
        $this->say($loan, $by, 'loan.longer', ['day' => Carbon::parse($due)->format('j M Y')]);
        $this->toCentre($loan, WorkNews::LoanLonger);
    }

    /**
     * At the door, in both directions. Without a photo nobody can say later who broke it.
     *
     * @param  array{key: string, at: ?string, late: bool, serial: string, state: string, words: string, name: string, erased: bool, clean: bool}  $said
     */
    public function carry(Loan $loan, string $way, array $said, bool $rightCode, ?string $jpg, CrewMember $me): void
    {
        $loan = Loan::query()->with(['machine.vendor', 'job.vendor'])->where('vendor_id', $me->vendor_id)->lockForUpdate()->findOrFail($loan->id);
        $at = $this->steps->time($said['at'], $loan->created_at);

        if (! $this->steps->first($said['key'], $me, "loan_{$way}", $loan->id, $at, ['late' => $said['late'], 'code' => $rightCode, 'state' => $said['state'], 'clean' => $said['clean']])) {
            return;
        }

        // After the work nobody is named any more, so a step that is sent twice still finds it.
        $loan->crew_id === $me->id && $loan->stage === ($way === 'out' ? 'agreed' : 'out') || throw new Refusal('This one is done already.');
        NoticeDesk::plain($said['serial']) === $loan->machine->serial_plain || throw new Refusal("This is not the loan machine. It has number {$loan->machine->serial}.");
        $jpg === null && throw new Refusal('Take a photo of the machine first.');
        $way === 'out' && ! in_array($said['state'], ['good', 'used'], true) && throw new Refusal('Do not hand over a machine that is broken or not complete.');
        $way === 'back' && ! $said['clean'] && throw new Refusal('Let the centre clean it first. Nobody carries a machine with blood or dirt on it.');
        $way === 'back' && $loan->machine->keeps_data && ! $said['erased'] && throw new Refusal('Names or pictures of patients are inside. Let the centre delete them first.');
        $loan->update([
            'stage' => $way, "{$way}_at" => $at, "{$way}_state" => $said['state'], "{$way}_words" => $said['words'] ?: null, "{$way}_by" => $me->name, "{$way}_signer" => $said['name'], "{$way}_proof" => $rightCode ? 'code' : 'wait', "{$way}_photo" => true,
            'crew_id' => null, 'day' => null, 'code' => null, ...($way === 'back' ? ['erased' => $loan->machine->keeps_data ? true : null] : []),
        ]);
        $way === 'back' && $loan->machine->update(['stage' => in_array($said['state'], ['broken', 'parts'], true) ? 'repair' : 'home']);
        $this->proofs->keepAt(self::photo($loan, $way), $jpg);
        $this->context->run($loan->for_centre_id, fn () => $this->machines->fromLoan($loan));
        $this->say($loan, $me, "loan.{$way}", ['state' => $this->rules->title('states', $said['state'])]);
        $way === 'back' && in_array($said['state'], ['broken', 'parts'], true) && $this->toVendor($loan, WorkNews::WorkNeedsYou);
    }

    /** The centre looked at the state itself, because nobody said the code. */
    public function sign(Loan $loan, StaffMember $by): void
    {
        $loan = $this->fresh($loan, ['out', 'back']);
        $way = $loan->stage;
        $loan->getAttribute("{$way}_proof") === 'wait' || throw new Refusal('Somebody has signed already.');
        $loan->update(["{$way}_proof" => 'centre', "{$way}_signer" => $by->name]);
        $this->say($loan, $by, 'loan.signed');
    }

    public function lost(Loan $loan, VendorMember $by): void
    {
        $loan = $this->fresh($loan, ['out']);
        $loan->update(['stage' => 'lost', 'crew_id' => null, 'code' => null]);
        LoanMachine::query()->whereKey($loan->loan_machine_id)->update(['stage' => 'gone']);
        $this->context->run($loan->for_centre_id, fn () => $this->machines->fromLoan($loan));
        $this->say($loan, $by, 'loan.lost');
        $this->toCentre($loan, WorkNews::LoanLate);
    }

    public static function photo(Loan $loan, string $way): string
    {
        return "loans/{$loan->id}-{$way}";
    }

    /** @param  array<string, string>  $details */
    private function say(Loan $loan, StaffMember|VendorMember|CrewMember|null $by, string $action, array $details = []): void
    {
        $this->talk->step($loan->for_centre_id, $loan->job->centre_name, $loan->job->vendor, $by, $action, ['number' => (string) $loan->number, 'machine' => $loan->machine->name, ...$details]);
    }

    public function toCentre(Loan $loan, WorkNews $news): void
    {
        $this->talk->toCentre($loan->for_centre_id, $loan->job->centre_name, [$loan->job->asked_by, $loan->agreed_by], $news, $loan->number, route('centre.machine', $loan->job->machine_id));
    }

    public function toVendor(Loan $loan, WorkNews $news): void
    {
        $this->talk->toVendor($loan->job->vendor, ServiceDesk::ROLES, $news, $loan->number, $loan->branch_id);
    }

    /** @param  list<string>  $stages */
    private function fresh(Loan $loan, array $stages): Loan
    {
        $loan = Loan::query()->with(['machine.vendor', 'job.vendor'])->lockForUpdate()->findOrFail($loan->id);

        return in_array($loan->stage, $stages, true) ? $loan : throw new Refusal('This has moved on. Look at it again.');
    }
}
