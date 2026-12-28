<?php

declare(strict_types=1);

namespace App\Machines;

use App\Activity\ActivityLog;
use App\Buying\OrderLine;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Delivery\SetupJob;
use App\Refusal;
use App\Safety\NoticeDesk;
use App\Service\Loan;
use App\Service\ServiceJob;
use App\Updates\Updates;
use Illuminate\Support\Carbon;

/**
 * The machines of a centre. Everybody can take one out of use at once. To use it again somebody has to say why it is safe,
 * and a machine that a technician called unsafe, or one with X-rays, needs a signed paper.
 */
final readonly class MachineBook
{
    public const string UPDATE = 'machines';

    public function __construct(private ActivityLog $log, private MachineRules $rules, private Updates $updates) {}

    /** @param  array<string, mixed>  $facts */
    public function add(array $facts, StaffMember $by): CentreMachine
    {
        $this->serialIsFree($facts['serial'], null);
        $machine = CentreMachine::create([...$facts, 'serial_plain' => NoticeDesk::plain($facts['serial'])]);
        $this->line($machine, 'added', '', $by->name);
        $this->log->centre($by, 'machine.added', ['machine' => $machine->name]);

        return $machine;
    }

    /** @param  array<string, mixed>  $facts */
    public function change(CentreMachine $machine, array $facts, StaffMember $by): void
    {
        $machine = $this->fresh($machine);
        $machine->loan_id === null || throw new Refusal('This machine belongs to the vendor. Only the vendor changes its facts.');
        $this->serialIsFree($facts['serial'], $machine->id);
        // Its certificate names this number.
        $machine->setup_job_id !== null && NoticeDesk::plain($facts['serial']) !== $machine->serial_plain && throw new Refusal('The number stands on the certificate, so it stays. Another number is another machine: add that one.');
        $before = $machine->only(['service_on', 'check_on']);
        $machine->update([...$facts, 'serial_plain' => NoticeDesk::plain($facts['serial']), 'told' => []]);
        $moved = array_filter(['service' => $before['service_on'] !== $machine->service_on, 'test' => $before['check_on'] !== $machine->check_on]);
        $this->line($machine, 'changed', $moved === [] ? '' : 'New day for the '.implode(' and the ', array_keys($moved)), $by->name);
        $this->log->centre($by, 'machine.changed', ['machine' => $machine->name]);
    }

    /** Works at once, for everybody. Twice is fine. */
    public function out(CentreMachine $machine, string $why, string $words, StaffMember $by): void
    {
        $machine = $this->fresh($machine);

        if ($machine->stage !== 'use') {
            return;
        }

        $machine->update(['stage' => 'out', 'out_why' => $why, 'out_words' => $words ?: null, 'out_at' => now()]);
        $this->line($machine, 'out', trim($this->rules->title('outWhys', $why).". {$words}", '. '), $by->name);
        $this->log->centre($by, 'machine.out', ['machine' => $machine->name, 'why' => $this->rules->title('outWhys', $why)]);
    }

    public function use(CentreMachine $machine, string $why, StaffMember $by): void
    {
        $machine = $this->fresh($machine);
        $machine->stage === 'out' || throw new Refusal($machine->stage === 'away' ? 'It is in the workshop. It comes back with a paper of the technician.' : 'It is in use already.');
        $not = $this->whyNotUse($machine);
        $not === null || throw new Refusal($not);
        $machine->update(['stage' => 'use', 'out_why' => null, 'out_words' => null, 'out_at' => null]);
        $this->line($machine, 'use', $why, $by->name);
        $this->log->centre($by, 'machine.use', ['machine' => $machine->name, 'why' => $why]);
    }

    /** Why a word of the centre is not enough. Null: it is. */
    public function whyNotUse(CentreMachine $machine): ?string
    {
        $bad = ServiceJob::ofCentre($machine->centre_id)->where('machine_id', $machine->id)->whereRaw("checks::text like '%\"no\"%'")->latest('number')->first();
        $later = $bad === null || ServiceJob::ofCentre($machine->centre_id)->where(['machine_id' => $machine->id, 'stage' => 'done'])->where('number', '>', $bad->number)->exists()
            || MachineLine::query()->where(['machine_id' => $machine->id, 'kind' => 'visit'])->where('created_at', '>=', $bad->ended_at ?? $bad->created_at)->exists();

        return match (true) {
            ! $later => 'The technician said that it is not safe. It opens when a technician was there again. Was it somebody else? Write it down under "Somebody was here".',
            $machine->radiation => 'A machine with X-rays needs a test by an approved body first. Write it down under "Somebody was here".',
            default => null,
        };
    }

    /**
     * Somebody outside the store looked after it.
     *
     * @param  array{kind: string, day: string, who: string, good: bool, words: string, next: ?string}  $said
     */
    public function visited(CentreMachine $machine, array $said, StaffMember $by): void
    {
        $machine = $this->fresh($machine);
        $machine->stage === 'away' && throw new Refusal('It is in the workshop of the vendor. The paper of the vendor opens it.');
        $changes = $said['good'] ? ['stage' => 'use', 'out_why' => null, 'out_words' => null, 'out_at' => null] : ($machine->stage === 'use' ? ['stage' => 'out', 'out_why' => 'broken', 'out_words' => $said['words'] ?: null, 'out_at' => now()] : []);
        $said['good'] && $said['next'] !== null && $changes[$said['kind'] === 'check' ? 'check_on' : 'service_on'] = $said['next'];
        $machine->update([...$changes, 'told' => []]);
        $day = Carbon::parse($said['day'])->format('j M Y');
        $this->line($machine, 'visit', mb_substr("{$this->rules->title('kinds', $said['kind'])} by {$said['who']} on {$day}: ".($said['good'] ? 'good' : 'not good').($said['words'] === '' ? '' : ". {$said['words']}"), 0, 500), $by->name);
        $this->log->centre($by, 'machine.visit', ['machine' => $machine->name, 'who' => $said['who']]);
    }

    public function gone(CentreMachine $machine, string $why, bool $erased, StaffMember $by): void
    {
        $machine = $this->fresh($machine);
        $machine->loan_id === null || throw new Refusal('This machine belongs to the vendor. It leaves the list when they took it back.');
        $machine->keeps_data && ! $erased && throw new Refusal('Data of patients is inside. Delete it first, or have the memory destroyed, and tick it.');
        ServiceJob::ofCentre($machine->centre_id)->where('machine_id', $machine->id)->whereNotIn('stage', ServiceJob::ENDED)->exists() && throw new Refusal('A vendor still works on it. Finish or cancel that first.');
        $machine->update(['stage' => 'gone', 'out_at' => now()]);
        $this->line($machine, 'gone', $why.($machine->keeps_data ? '. Data of patients was deleted' : '').($machine->radiation ? '. '.Country::here()->offices['medicines'].' has to know it too' : ''), $by->name);
        $this->log->centre($by, 'machine.gone', ['machine' => $machine->name, 'why' => $why]);
    }

    /** Safe and signed, or not safe: the list of the centre follows by itself. Runs inside the centre. */
    public function fromCertificate(SetupJob $job, Centre $centre): void
    {
        if ($job->stage !== 'done' || ! $this->updates->has(self::UPDATE, $centre) || CentreMachine::query()->where('setup_job_id', $job->id)->exists()) {
            return;
        }

        $line = OrderLine::query()->findOrFail($job->order_line_id);
        $today = ($job->ended_at ?? now())->copy()->setTimezone(Country::of($centre->country)->timezone);
        $facts = ['name' => $job->product, 'radiation' => $job->radiation, 'vendor_id' => $job->vendor_id, 'got_on' => $today->toDateString(), 'warranty_until' => $today->copy()->addMonthsNoOverflow(max($line->warranty, $this->rules->number('warrantyMonths')))->toDateString(), 'service_on' => $job->next_on];
        // Somebody of the centre typed it in before the technician was finished.
        $known = CentreMachine::query()->where('serial_plain', NoticeDesk::plain($job->serial))->where('stage', '<>', 'gone')->whereNull('setup_job_id')->whereNull('loan_id')->first();

        if ($known !== null) {
            $known->update([...$facts, 'name' => $known->name, 'setup_job_id' => $job->id, 'told' => []]);
        } else {
            // Two makers can use the same number. The list of the centre stays as it is, and this one stands beside it.
            $taken = CentreMachine::query()->where('serial_plain', NoticeDesk::plain($job->serial))->where('stage', '<>', 'gone')->exists();
            $known = CentreMachine::create([...$facts, 'serial' => (string) $job->serial, 'serial_plain' => $taken ? '' : NoticeDesk::plain($job->serial), 'setup_job_id' => $job->id]);
        }

        $this->line($known, 'service', "Set up, certificate {$job->number}", (string) $job->worker);
    }

    /** What the vendor did stands in the life of the machine. Runs inside the centre. */
    public function fromJob(ServiceJob $job): void
    {
        $machine = CentreMachine::query()->lockForUpdate()->find($job->machine_id);

        if ($machine === null || $machine->stage === 'gone') {
            return;
        }

        $say = "{$this->rules->title('kinds', $job->kind)} {$job->number}: {$job->words}";
        [$kind, $changes] = match ($job->stage) {
            'done' => ['service', ['stage' => 'use', 'out_why' => null, 'out_words' => null, 'out_at' => null, $job->kind === 'check' ? 'check_on' : 'service_on' => $job->next_on ?? ($job->kind === 'check' ? $machine->check_on : $machine->service_on)]],
            'away' => ['away', ['stage' => 'away', 'out_at' => $machine->out_at ?? now()]],
            default => ['out', ['stage' => 'out', 'out_why' => 'broken', 'out_words' => mb_substr((string) $job->words, 0, 300), 'out_at' => $machine->out_at ?? now()]],
        };
        $machine->update([...$changes, 'told' => []]);
        $this->line($machine, $kind, mb_substr($say, 0, 500), (string) $job->worker, $job->id);
    }

    /** A loan stands in the list too, so everybody sees whose it is and until when. Runs inside the centre. */
    public function fromLoan(Loan $loan): void
    {
        $own = $loan->machine;
        $machine = CentreMachine::query()->where('loan_id', $loan->id)->first();

        if ($loan->stage === 'out' && $machine === null) {
            $taken = CentreMachine::query()->where('serial_plain', $own->serial_plain)->where('stage', '<>', 'gone')->exists();
            $machine = CentreMachine::create(['name' => $own->name, 'serial' => $own->serial, 'serial_plain' => $taken ? '' : $own->serial_plain, 'radiation' => $own->radiation, 'keeps_data' => $own->keeps_data, 'vendor_id' => $loan->vendor_id, 'loan_id' => $loan->id, 'got_on' => now()->toDateString(), 'service_on' => $own->good_until, 'stage' => $loan->out_state === 'broken' ? 'out' : 'use', 'out_why' => $loan->out_state === 'broken' ? 'broken' : null]);
            $this->line($machine, 'added', "On loan, number {$loan->number}", (string) $loan->out_by);
        } elseif ($machine !== null && in_array($loan->stage, ['back', 'lost'], true)) {
            $machine->update(['stage' => 'gone', 'out_at' => now()]);
            $this->line($machine, 'gone', $loan->stage === 'back' ? 'Went back to the vendor' : 'Lost', (string) ($loan->back_by ?? $loan->machine->vendor->name));
        }
    }

    public function line(CentreMachine $machine, string $kind, string $words, string $actor, ?string $job = null): void
    {
        MachineLine::create(['machine_id' => $machine->id, 'kind' => $kind, 'words' => $words, 'actor' => $actor, 'job_id' => $job]);
    }

    private function serialIsFree(string $serial, ?string $but): void
    {
        $plain = NoticeDesk::plain($serial);
        $other = $plain === '' ? null : CentreMachine::query()->where('serial_plain', $plain)->where('stage', '<>', 'gone')->when($but, fn ($q, string $id) => $q->whereKeyNot($id))->first();
        $other === null || throw new Refusal("{$other->name} has this serial number already. Look at the plate again.");
    }

    private function fresh(CentreMachine $machine): CentreMachine
    {
        $machine = CentreMachine::query()->lockForUpdate()->findOrFail($machine->id);

        return $machine->stage === 'gone' ? throw new Refusal('This machine is not here any more.') : $machine;
    }
}
