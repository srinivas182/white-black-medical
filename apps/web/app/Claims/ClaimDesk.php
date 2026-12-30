<?php

declare(strict_types=1);

namespace App\Claims;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\AfterCare\CareFirst;
use App\Bills\Bill;
use App\Bills\PayWay;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\ClaimStart\Tries;
use App\Country\Country;
use App\Diary\Visit;
use App\Patients\Patient;
use App\Prices\Payer;
use App\Refusal;
use App\Updates\Updates;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** One claim for each bill of a medical aid. A claim gets ready here. A person sends it by hand, or the link takes it. */
final readonly class ClaimDesk
{
    public const string UPDATE = 'claims';

    public function __construct(private ClaimRules $rules, private ClaimCheck $check, private ClaimPacket $packet, private Updates $updates, private ActivityLog $log, private Tries $tries, private CareFirst $first) {}

    public function on(Centre $centre): bool
    {
        return $this->updates->has(self::UPDATE, $centre);
    }

    /** Called when a bill is made. */
    public function fromBill(Bill $bill, Centre $centre): void
    {
        $bill->payer === Payer::MedicalAid && $bill->corrects_id === null && $bill->total_cents > 0 && $this->on($centre) && $this->start(collect([$bill]), $centre);
    }

    /** The bill was cancelled, so there is nothing to claim. */
    public function billGone(Bill $bill, StaffMember $by): void
    {
        $claim = Claim::query()->where('bill_id', $bill->id)->where('state', '<>', 'gone')->lockForUpdate()->first();

        if ($claim !== null) {
            $sent = in_array($claim->state, ['given', 'going'], true);
            $claim->update(['state' => 'gone']);
            $this->tries->ends($claim, 'stopped');
            $this->line($claim, $sent ? 'The bill was cancelled. The claim was sent already: tell the medical aid' : 'The bill was cancelled', $by->name);
        }
    }

    /** @return Collection<int, Bill> Bills from before, which can still be sent and of which the medical aid has paid nothing */
    public function older(Centre $centre): Collection
    {
        $from = Country::of($centre->country)->today()->subMonthsNoOverflow($this->rules->lateMonths)->toDateString();

        return Bill::query()->where('payer', Payer::MedicalAid)->whereNull('corrects_id')->where('total_cents', '>', 0)->where('day', '>', $from)->whereDoesntHave('creditNote')->whereDoesntHave('payments', fn ($q) => $q->where('way', PayWay::MedicalAid))->whereNotIn('id', Claim::query()->select('bill_id'))->oldest('number')->limit(500)->get()->toBase();
    }

    public function bringIn(Centre $centre): int
    {
        return $this->start($this->older($centre), $centre);
    }

    /**
     * Only the person who treated. When that person has left, another one who may read the file.
     *
     * @param  list<array{code: string, words: string}>  $codes
     */
    public function confirm(string $id, array $codes, StaffMember $me): void
    {
        DB::transaction(function () use ($id, $codes, $me): void {
            $claim = $this->locked($id, ['open']);
            $this->mayConfirm($claim, $me) || throw new Refusal('Only the person who treated confirms the codes.');
            $before = array_column($claim->codes ?? [], 'code');
            $claim->update(['codes' => $codes, 'confirmed_by' => $me->id, 'confirmed_at' => now(), 'question' => null, 'looked' => []]);
            $now = array_column($codes, 'code');
            $this->line($claim, ($before === [] ? 'Codes confirmed: ' : 'Codes changed from '.implode(', ', $before).' to ').implode(', ', $now), $me->name);
            $this->log->centre($me, 'claim.codes', ['number' => (string) $claim->bill->number], patientId: $claim->patient_id);
        });
    }

    public function mayConfirm(Claim $claim, StaffMember $me): bool
    {
        if ($claim->person_id === null || ! $me->may(Ability::ConfirmCodes)) {
            return false;
        }

        return $claim->person_id === $me->id || StaffMember::query()->whereKey($claim->person_id)->where('status', 'stopped')->exists();
    }

    /** A question about the codes. The codes wait again until the person has looked. */
    public function ask(string $id, string $words, StaffMember $me): void
    {
        DB::transaction(function () use ($id, $words, $me): void {
            $claim = $this->locked($id, ['open']);
            $claim->person_id === null && throw new Refusal('Nobody stands on this bill as the person who treated.');
            $claim->update(['question' => $words, 'confirmed_at' => null, 'looked' => []]);
            $this->line($claim, "Asked about the codes: {$words}", $me->name);
        });
    }

    /** @param  array{auth: string, authUntil: ?string, referral: string}  $extra */
    public function extra(string $id, array $extra, StaffMember $me): void
    {
        DB::transaction(function () use ($id, $extra, $me): void {
            $claim = $this->locked($id, ['open']);
            $claim->update(['extra' => $extra]);
            $this->line($claim, 'Yes of the medical aid and who sent the patient: written down', $me->name);
        });
    }

    /**
     * Finished. What stops it has to be repaired, and what is only odd needs somebody who has looked at it.
     *
     * @param  list<string>  $looked
     */
    public function ready(string $id, array $looked, Centre $centre, StaffMember $me): void
    {
        DB::transaction(function () use ($id, $looked, $centre, $me): void {
            $claim = $this->locked($id, ['open']);
            $problems = $this->check->of(collect([$claim]), Country::of($centre->country)->today()->toDateString())[$claim->id];
            $keys = array_values(array_unique(array_column($problems, 'key')));
            $stops = array_filter($keys, fn (string $k): bool => $this->rules->problems[$k]['stop']);
            $stops === [] || throw new Refusal('Not finished yet: '.$this->rules->problems[reset($stops)]['title'].'.');
            $odd = array_values(array_diff($keys, $looked));
            $odd === [] || throw new Refusal('Something is new. Look at it first: '.$this->rules->problems[$odd[0]]['title'].'.');
            $claim->update(['state' => 'ready', 'looked' => $keys, 'packet' => $this->packet->make($claim, $centre), 'ready_by' => $me->id, 'ready_at' => now(), 'first_ready_at' => $claim->first_ready_at ?? now()]);
            $this->line($claim, 'Checked and finished'.($keys === [] ? '' : '. Looked at: '.implode(', ', array_map(fn (string $k): string => $this->rules->problems[$k]['title'], $keys))), $me->name);
            $this->log->centre($me, 'claim.ready', ['number' => (string) $claim->bill->number], patientId: $claim->patient_id);
        });
    }

    /** Sent by hand: there is no link to a claims switch yet. */
    public function given(string $id, string $way, string $on, string $reference, Centre $centre, StaffMember $me): void
    {
        $on > Country::of($centre->country)->today()->toDateString() && throw new Refusal('This day has not come yet.');
        DB::transaction(function () use ($id, $way, $on, $reference, $me): void {
            $claim = $this->locked($id, ['ready']);
            $claim->update(['state' => 'given', 'given' => ['way' => $way, 'on' => $on, 'reference' => $reference, 'by' => $me->name]]);
            $this->tries->leaves($claim, 'hand', $on);
            $this->line($claim, $this->rules->words('giveWays')[$way].', '.Carbon::parse($on)->format('j M Y').($reference === '' ? '' : ". Reference {$reference}"), $me->name);
            $this->log->centre($me, 'claim.given', ['number' => (string) $claim->bill->number], patientId: $claim->patient_id);
        });
    }

    /** Off to the medical aid. From now on nobody changes it until there is an answer. */
    public function leaves(string $id, StaffMember $me): Claim
    {
        return DB::transaction(function () use ($id, $me): Claim {
            $claim = $this->locked($id, ['ready']);
            $claim->update(['state' => 'going']);
            $this->tries->leaves($claim, 'link');
            $this->line($claim, 'Sent through the link', $me->name);
            $this->log->centre($me, 'claim.sent', ['number' => (string) $claim->bill->number], patientId: $claim->patient_id);

            return $claim;
        });
    }

    /** @param  array{accepted: bool, reference: string, reason: string, cents: ?int}  $said */
    public function answered(Claim $claim, array $said, Centre $centre): void
    {
        $today = Country::of($centre->country)->today();

        if ($said['accepted']) {
            $claim->update(['state' => 'given', 'given' => ['way' => 'link', 'on' => $today->toDateString(), 'reference' => $said['reference'], 'by' => 'the link']]);
            $this->line($claim, "The medical aid has it. Reference {$said['reference']}", 'The medical aid');

            return;
        }

        $claim->update(['state' => 'open', 'looked' => [], 'packet' => null, 'ready_by' => null, 'ready_at' => null, 'given' => null, 'back_until' => $today->copy()->addDays($this->rules->fixDays)->toDateString()]);
        $this->tries->ends($claim, 'refused', $said['reason']);
        $this->line($claim, "Refused: {$said['reason']}", 'The medical aid');
    }

    /** The patient said no before the claim arrived. */
    public function withdrawn(Claim $claim): void
    {
        $claim->update(['state' => 'open', 'looked' => [], 'packet' => null, 'ready_by' => null, 'ready_at' => null]);
        $this->tries->ends($claim, 'stopped');
        $this->line($claim, 'Stopped before it arrived: the patient does not want the code to go to the medical aid', 'The program');
    }

    /** No answer came, and somebody goes on by hand. */
    public function stays(string $id, string $why, StaffMember $me): void
    {
        $claim = $this->locked($id, ['going']);
        $claim->update(['state' => 'ready']);
        $this->tries->ends($claim, 'silent');
        $this->line($claim, "Not waiting for the link any more: {$why}", $me->name);
    }

    /** Opened again: a mistake of our own, or the medical aid has sent it back. */
    public function back(string $id, bool $theirs, string $why, Centre $centre, StaffMember $me): void
    {
        DB::transaction(function () use ($id, $theirs, $why, $centre, $me): void {
            $claim = $this->locked($id, ['ready', 'given', 'closed']);
            $theirs && $claim->state !== 'given' && throw new Refusal('This claim was not sent yet.');
            // The days began when the medical aid answered, not when somebody opens it here.
            $until = $theirs ? (ClaimAnswer::query()->find($claim->answer_id)->until ?? Country::of($centre->country)->today()->addDays($this->rules->fixDays)->toDateString()) : $claim->back_until;
            $claim->update(['state' => 'open', 'looked' => [], 'packet' => null, 'ready_by' => null, 'ready_at' => null, 'given' => null, 'closed' => null, 'back_until' => $until, 'answer_id' => null, 'answer_kind' => null]);
            $this->tries->ends($claim, $theirs ? 'refused' : 'stopped', $theirs ? $why : '');
            $this->line($claim, ($theirs ? 'The medical aid sent it back: ' : 'Opened again: ').$why, $me->name);
        });
    }

    public function close(string $id, string $reason, string $why, StaffMember $me): void
    {
        DB::transaction(function () use ($id, $reason, $why, $me): void {
            $claim = $this->locked($id, ['open', 'ready']);
            $claim->update(['state' => 'closed', 'closed' => $reason]);
            $this->line($claim, 'No claim: '.$this->rules->words('closeReasons')[$reason].($why === '' ? '' : ". {$why}"), $me->name);
            $this->log->centre($me, 'claim.closed', ['number' => (string) $claim->bill->number], patientId: $claim->patient_id);
        });
    }

    /** @param  array{way: string, active: string, left: string, cents: ?int, reference: string, words: string, key: string}  $said */
    public function asked(Patient $patient, array $said, Centre $centre, StaffMember $me): void
    {
        $aid = $patient->medical_aid ?? throw new Refusal('First write the medical aid into the file.');

        if (BenefitCheck::query()->where('key', $said['key'])->exists()) {
            return;
        }

        $this->first->stop($patient->id);
        BenefitCheck::create(['patient_id' => $patient->id, 'day' => Country::of($centre->country)->today()->toDateString(), 'way' => $said['way'], 'active' => $said['active'], 'left_over' => $said['left'], 'cents' => $said['cents'], 'words' => ['reference' => $said['reference'], 'words' => $said['words']], 'member' => ClaimCheck::membership($aid), 'asked_by' => $me->id, 'key' => $said['key']]);
        $this->log->centre($me, 'claim.asked', ['person' => $patient->name()], patientId: $patient->id);
    }

    public function member(Patient $patient, string $name): void
    {
        ClaimPerson::query()->updateOrCreate(['patient_id' => $patient->id], ['member' => $name]);
    }

    /** The patient decides if the code of the illness may go to the medical aid, and can change it at any time. */
    public function agree(Patient $patient, bool $yes, string $way, Centre $centre, StaffMember $me): void
    {
        ClaimPerson::query()->updateOrCreate(['patient_id' => $patient->id], ['agreed' => $yes, 'agreed_on' => Country::of($centre->country)->today()->toDateString(), 'agreed_way' => $way, 'agreed_by' => $me->id]);
        $this->log->centre($me, $yes ? 'claim.agreed' : 'claim.refused', ['person' => $patient->name()], patientId: $patient->id);

        if (! $yes) {
            // What was finished and not sent yet has to stop.
            foreach (Claim::query()->where('patient_id', $patient->id)->where('state', 'ready')->lockForUpdate()->get() as $claim) {
                $claim->update(['state' => 'open', 'looked' => [], 'packet' => null, 'ready_by' => null, 'ready_at' => null]);
                $this->line($claim, 'Stopped: the patient does not want the code to go to the medical aid', $me->name);
            }
        }
    }

    /** @param  Collection<int, Bill>  $bills */
    private function start(Collection $bills, Centre $centre): int
    {
        $zone = Country::of($centre->country)->timezone;
        $visits = Visit::query()->whereIn('bill_id', $bills->pluck('id')->all())->get()->keyBy('bill_id');
        $made = 0;

        foreach ($bills as $bill) {
            $visit = $visits->get($bill->id);
            $day = $visit === null ? $bill->day : min($bill->day, Carbon::parse($visit->starts_at)->setTimezone($zone)->toDateString());
            $claim = Claim::query()->firstOrCreate(['bill_id' => $bill->id], ['patient_id' => $bill->patient_id, 'person_id' => $bill->staff_member_id, 'visit_id' => $visit?->id, 'day' => $day, 'until' => $this->rules->until($day)]);

            if ($claim->wasRecentlyCreated) {
                $this->line($claim, "Started from bill {$bill->number}", 'The program');
                $made++;
            }
        }

        return $made;
    }

    /** @param  list<string>  $states */
    private function locked(string $id, array $states): Claim
    {
        $claim = Claim::query()->lockForUpdate()->findOrFail($id);
        in_array($claim->state, $states, true) || throw new Refusal(match ($claim->state) {
            'gone' => 'The bill was cancelled. Nothing can be claimed.', 'ready' => 'This claim is finished. Open it again to change it.', 'given' => 'This claim was sent. Open it again to change it.', 'closed' => 'This claim is closed. Open it again to change it.', 'going' => 'This claim is on its way to the medical aid. Wait for the answer.', default => 'This claim is not finished yet.',
        });

        return $claim;
    }

    private function line(Claim $claim, string $words, string $actor): void
    {
        ClaimLine::create(['claim_id' => $claim->id, 'words' => $words, 'actor' => $actor]);
    }
}
