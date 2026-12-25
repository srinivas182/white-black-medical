<?php

declare(strict_types=1);

namespace App\Delivery;

use App\Buying\News;
use App\Buying\OrderTalk;
use App\Centres\StaffMember;
use App\Refusal;
use App\Safety\NoticeDesk;
use App\Shop\VendorMember;
use Illuminate\Support\Carbon;

/** A machine is set up, proved to be safe, and signed for by the centre. Not safe: nobody may use it, and it stays open. */
final readonly class SetupDesk
{
    public function __construct(private DeliveryRules $rules, private OrderTalk $talk, private CrewSteps $steps, private Proofs $proofs) {}

    public function plan(SetupJob $job, CrewMember $to, string $day, VendorMember $by): void
    {
        $job = $this->fresh($job, ['open', 'planned', 'unsafe']);

        if ($to->branch_id !== $job->branch_id || $to->status === 'stopped' || ! $to->does(CrewMember::TECHNICIAN)) {
            throw new Refusal('Choose a technician of this branch.');
        }

        // A new code for each visit. It stands on the page of the order.
        $job->update(['technician_id' => $to->id, 'day' => $day, 'stage' => $job->stage === 'unsafe' ? 'unsafe' : 'planned', 'code' => DoorCode::make(), 'code_tries' => 0]);
        $when = Carbon::parse($day)->format('j M Y');
        $this->talk->step($job->order, $by, 'setup_planned', "comes to set up {$job->product} on {$when}", ['product' => $job->product, 'day' => $when]);
        $this->talk->newsToCentre($job->order, News::TechnicianComes);
    }

    /**
     * @param  array{key: string, at: ?string, late: bool, serial: string, checks: array<string, string>, reading: string, words: string, next_on: ?string, name: string, code: string}  $said
     */
    public function finish(SetupJob $job, array $said, bool $rightCode, ?string $jpg, CrewMember $me): void
    {
        $job = SetupJob::query()->with('order.vendor')->where('technician_id', $me->id)->lockForUpdate()->findOrFail($job->id);
        $at = $this->steps->time($said['at'], $job->created_at);

        if (! $this->steps->first($said['key'], $me, 'machine', $job->id, $at, ['late' => $said['late'], 'code' => $rightCode, ...$said['checks']])) {
            return;
        }

        in_array($job->stage, ['planned', 'unsafe'], true) || throw new Refusal('This machine is finished already.');
        $list = $this->rules->checks($job->radiation);
        $checks = [];

        foreach ($list as $check) {
            $answer = $said['checks'][$check['key']] ?? throw new Refusal("Answer this one too: {$check['title']}.");

            if ($answer === 'not' && $check['must']) {
                throw new Refusal("This one is always needed: {$check['title']}.");
            }

            $checks[$check['key']] = $answer;
        }

        $serial = trim($said['serial']);

        if ($serial === '') {
            throw new Refusal('Type the serial number that stands on the machine.');
        }

        if (($checks['measures'] ?? '') === 'ok' && $said['reading'] === '') {
            throw new Refusal('Write both numbers down: of the machine, and of the tested device.');
        }

        $unsafe = in_array('no', $checks, true);
        $problems = [];

        if ($job->sent_serial !== null && NoticeDesk::plain($serial) !== NoticeDesk::plain($job->sent_serial)) {
            $said['late'] || throw new Refusal("The warehouse sent number {$job->sent_serial}. Look at the plate again. If it really is another machine, stop and call your manager.");
            $problems[] = "The machine has number {$serial}, but {$job->sent_serial} was sent";
        }

        if ($unsafe && $said['words'] === '') {
            throw new Refusal('Say what is wrong, so the next person knows.');
        }

        if (! $unsafe && $said['name'] === '') {
            throw new Refusal('Type who you showed it to.');
        }

        $said['code'] !== '' && ! $rightCode && $problems[] = 'The code was wrong. The centre has to sign';
        $job->update([
            'stage' => $unsafe ? 'unsafe' : 'done', 'serial' => $serial, 'checks' => $checks, 'reading' => $said['reading'] ?: null, 'words' => $said['words'] ?: null, 'next_on' => $unsafe ? null : $said['next_on'], 'worker' => $me->name, 'ended_at' => $at, 'photo' => $jpg !== null,
            'signer' => $unsafe ? null : $said['name'], 'proof' => $unsafe ? null : ($rightCode ? 'code' : 'wait'), 'signed_at' => $rightCode && ! $unsafe ? $at : null, 'problem' => $problems === [] ? null : mb_substr(implode('. ', $problems), 0, 300), 'code' => null,
        ]);
        $this->talk->step($job->order, $me, $unsafe ? 'setup_unsafe' : 'setup_done', $unsafe ? "says {$job->product} is not safe yet. Do not use it" : "set up {$job->product}, certificate {$job->number}", ['product' => $job->product, 'certificate' => (string) $job->number]);
        $unsafe ? $this->talk->newsToCentre($job->order, News::MachineNotSafe) : ($rightCode || $this->talk->newsToCentre($job->order, News::MachineToSign));
        ($unsafe || $problems !== []) && $this->talk->toBranch($job->order, News::DeliveryNeedsYou);
        $jpg === null || $this->proofs->keep($job, $jpg);
    }

    /** The centre looked at it itself. */
    public function sign(SetupJob $job, StaffMember $by): void
    {
        $job = $this->fresh($job, ['done']);

        if ($job->isSigned()) {
            throw new Refusal('Somebody has signed already.');
        }

        $job->update(['proof' => 'centre', 'signer' => $by->name, 'signed_at' => now(), 'problem' => null]);
        $this->talk->step($job->order, $by, 'setup_signed', "signed for {$job->product}, certificate {$job->number}", ['product' => $job->product, 'certificate' => (string) $job->number]);
    }

    /** @param  list<string>  $stages */
    private function fresh(SetupJob $job, array $stages): SetupJob
    {
        $job = SetupJob::query()->with('order.vendor')->lockForUpdate()->findOrFail($job->id);

        return in_array($job->stage, $stages, true) ? $job : throw new Refusal('This machine has moved on. Look at it again.');
    }
}
