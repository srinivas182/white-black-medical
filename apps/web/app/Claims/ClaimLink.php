<?php

declare(strict_types=1);

namespace App\Claims;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\ClaimStart\ClaimStarts;
use App\Connections\Catalogue;
use App\Connections\ClaimService;
use App\Connections\Connection;
use App\Connections\Connections;
use App\Connections\SendFailed;
use App\Country\Country;
use App\Diary\Visit;
use App\Diary\VisitState;
use App\Patients\Patient;
use App\Refusal;
use App\Updates\Updates;
use Closure;
use Illuminate\Support\Carbon;

/**
 * Asks medical aids and takes claims there, through the service of the centre. Everything waits in a list first,
 * so a slow or broken line stops nobody. The ID of a job is its key at the service: the same claim never counts twice.
 */
final readonly class ClaimLink
{
    public const string UPDATE = 'claims-link';

    public function __construct(private Connections $connections, private Catalogue $catalogue, private ClaimRules $rules, private ClaimDesk $desk, private ClaimNumbers $numbers, private Updates $updates, private ClaimAnswers $answers, private SwitchGate $gate) {}

    public function on(Centre $centre): bool
    {
        return $this->desk->on($centre) && $this->updates->has(self::UPDATE, $centre);
    }

    /** Can something go out now? Only through a service that has passed its test. */
    public function works(Centre $centre): bool
    {
        $link = $this->on($centre) ? $this->connections->proven('claims') : null;

        // A real switch only with its certificate. HQ writes that down.
        return $link !== null && $this->gate->isApproved($link->service);
    }

    /** May something new go out? HQ lets each centre begin with a real switch. What is on its way goes on in any case. */
    public function begins(Centre $centre): bool
    {
        $link = $this->works($centre) ? $this->connections->proven('claims') : null;

        return $link !== null && ClaimStarts::may($centre, $link->service);
    }

    /** Somebody has a visit soon, or stands at the desk. The visits after that are asked about in the morning. */
    public function booked(Patient $patient, Visit $visit, Centre $centre, ?StaffMember $by): void
    {
        if ($patient->payer === 'medical_aid' && Carbon::parse($visit->starts_at)->lt(Country::of($centre->country)->today()->addDays($this->rules->aheadDays)) && $this->begins($centre) && $this->needs($patient, $centre)) {
            $this->line('ask', $patient, null, 'booked', $centre, $by);
        }
    }

    /** Whoever comes in the next days and was not asked about yet. */
    public function morning(Centre $centre): int
    {
        if (! $this->begins($centre)) {
            return 0;
        }

        $today = Country::of($centre->country)->today();
        $asked = 0;
        $visits = Visit::query()->where('state', VisitState::Booked)->whereBetween('starts_at', [$today->copy()->utc(), $today->copy()->addDays($this->rules->aheadDays)->utc()])->orderBy('starts_at')->limit(500)->pluck('patient_id')->unique();

        foreach (Patient::query()->whereKey($visits->all())->where('payer', 'medical_aid')->get() as $patient) {
            if ($this->needs($patient, $centre)) {
                $this->line('ask', $patient, null, 'morning', $centre, null);
                $asked++;
            }
        }

        return $asked;
    }

    /** One tap at the desk. */
    public function ask(Patient $patient, Centre $centre, StaffMember $me): void
    {
        $this->mustBegin($centre);
        $patient->medical_aid === null && throw new Refusal('First write the medical aid into the file.');
        $patient->unchecked && throw new Refusal('First check who this is.');
        $this->isOpen($patient->medical_aid['scheme']) || throw new Refusal("HQ has not opened {$patient->medical_aid['scheme']} for this link yet. Call them, as before.");
        $waiting = LinkJob::query()->where(['kind' => 'ask', 'patient_id' => $patient->id, 'state' => 'waiting'])->first();

        if ($waiting !== null) {
            // Tapped again: do not wait for the next round.
            $waiting->update(['next_at' => now()]);
            CarryLinkJob::dispatch($centre->id, $waiting->id)->afterCommit();

            return;
        }

        $this->line('ask', $patient, null, 'tap', $centre, $me);
    }

    /** A finished claim. The patient has agreed, or the claim would not be finished. */
    public function send(string $id, Centre $centre, StaffMember $me, ?string $batch = null): void
    {
        $this->mustBegin($centre);
        $claim = Claim::query()->findOrFail($id);
        $scheme = (string) ($claim->packet['aid']['scheme'] ?? '');
        $this->isOpen($scheme) || throw new Refusal("HQ has not opened {$scheme} for this link yet. Send this claim by hand, as before.");
        $claim = $this->desk->leaves($id, $me);
        $this->line('send', ClaimCheck::patients(collect([$claim]))[$claim->patient_id], $claim, 'tap', $centre, $me, $batch);
    }

    /** Does the link of this centre reach this medical aid? */
    public function isOpen(string $scheme): bool
    {
        $link = $this->connections->proven('claims');

        return $link !== null && $this->gate->isOpen($link->service, $scheme);
    }

    /** The bill was cancelled after the claim had gone. Nobody is to pay it. */
    public function takeBack(string $id, Centre $centre, StaffMember $me): void
    {
        $this->mustWork($centre);
        $claim = Claim::query()->lockForUpdate()->findOrFail($id);
        $claim->state === 'gone' || throw new Refusal('Only the claim of a cancelled bill can be taken back.');
        $this->sent($claim) ?? throw new Refusal('This claim did not go through the link. Call the medical aid.');
        $before = LinkJob::query()->where(['kind' => 'back', 'claim_id' => $id])->latest()->latest('id')->first();
        $before === null || ! in_array($before->state, ['waiting', 'done'], true) || throw new Refusal($before->state === 'done' ? 'It is taken back already.' : 'We are asking already. Wait a few minutes.');
        // Asked again: the try that nobody answered counts no more.
        $before?->update($before->state === 'lost' ? ['state' => 'stopped'] : []);
        $this->line('back', ClaimCheck::patients(collect([$claim]))[$claim->patient_id], $claim, 'tap', $centre, $me);
    }

    /** The newest time that it went out, also when nobody knows if it arrived. Its ID is what the medical aid knows. */
    public function sent(Claim $claim): ?LinkJob
    {
        return LinkJob::query()->where(['kind' => 'send', 'claim_id' => $claim->id])->where(fn ($q) => $q->where('state', 'done')->orWhereExists(fn ($q) => $q->selectRaw('1')->from('link_calls')->whereColumn('job_id', 'link_jobs.id')->where('what', 'send')))->latest()->latest('id')->first();
    }

    /** No answer after all tries. With the same key, so asking again is safe. */
    public function again(string $claim, Centre $centre): void
    {
        $this->mustWork($centre);
        $job = LinkJob::query()->where(['kind' => 'send', 'claim_id' => $claim, 'state' => 'lost'])->lockForUpdate()->first() ?? throw new Refusal('This claim does not wait for an answer.');
        // It starts with the question what became of it, not with the claim.
        $job->update(['state' => 'waiting', 'tries' => 1, 'next_at' => now(), 'note' => null]);
        CarryLinkJob::dispatch($centre->id, $job->id)->afterCommit();
    }

    /** Somebody has called the medical aid, and goes on by hand. */
    public function stop(string $claim, string $why, StaffMember $me): void
    {
        $job = LinkJob::query()->where(['kind' => 'send', 'claim_id' => $claim])->whereIn('state', ['waiting', 'lost'])->lockForUpdate()->first() ?? throw new Refusal('This claim is not on its way.');
        $job->state === 'waiting' && $job->tries < 2 && throw new Refusal('It left a moment ago. Wait a few minutes for the answer.');
        $job->update(['state' => 'stopped', 'done_at' => now()]);
        $this->desk->stays($claim, $why, $me);
    }

    /**
     * The first half, saved before anything leaves. When the program stops in the middle, the next try knows that something may have gone out.
     */
    public function depart(string $id): bool
    {
        $job = LinkJob::query()->lockForUpdate()->findOrFail($id);

        if ($job->state !== 'waiting' || $job->next_at->isFuture()) {
            return false;
        }

        // Nobody else takes it in the next minutes.
        $job->update(['tries' => $job->tries + 1, 'next_at' => now()->addMinutes(3)]);

        return true;
    }

    /** The second half: talk to the service. Only after depart. */
    public function carry(string $id, Centre $centre): void
    {
        $job = LinkJob::query()->lockForUpdate()->findOrFail($id);
        $claim = $job->claim_id === null ? null : Claim::query()->with('bill')->lockForUpdate()->findOrFail($job->claim_id);

        if ($job->state !== 'waiting') {
            return;
        }

        if ($claim !== null && $claim->state !== ($job->kind === 'back' ? 'gone' : 'going')) {
            // The bill was cancelled.
            $job->update(['state' => 'stopped', 'done_at' => now()]);

            return;
        }

        $link = $this->works($centre) ? $this->connections->proven('claims') : null;

        if ($link === null) {
            $job->update(['tries' => $job->tries - 1, 'note' => 'The link is off.', 'next_at' => now()->addMinutes(15)]);
            $this->tell($centre, null, false);

            return;
        }

        try {
            $service = $this->catalogue->claims($link->service);
            match (true) {
                $claim === null => $this->question($job, $service, $link, $centre),
                $job->kind === 'back' => $this->takeOut($job, $claim, $service, $link),
                default => $this->claim($job, $claim, $service, $link, $centre),
            };
            $this->tell($centre, $link, true);
        } catch (SendFailed $failed) {
            $this->later($job, $failed);
            // One claim without an answer says little. Is the line itself broken?
            $this->tell($centre, $link, $this->alive($link));
        }
    }

    /** @return list<string> Jobs whose time has come */
    public function due(): array
    {
        return array_values(LinkJob::query()->where('state', 'waiting')->where('next_at', '<=', now())->orderBy('next_at')->limit(200)->pluck('id')->all());
    }

    /** @return list<string> Claims that arrived, and nobody knows yet what is paid. Asked again after an hour */
    public function awaiting(Centre $centre, bool $now = false): array
    {
        return ! $this->answers->on($centre) || ! $this->works($centre) ? [] : array_values(LinkJob::query()->join('claims as c', 'c.id', '=', 'link_jobs.claim_id')->where(['link_jobs.kind' => 'send', 'link_jobs.state' => 'done', 'c.state' => 'given'])->whereNull('c.answer_id')
            // Sent a second time: only the newest one counts.
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('link_jobs as n')->whereColumn('n.claim_id', 'link_jobs.claim_id')->where('n.kind', 'send')->whereColumn('n.created_at', '>', 'link_jobs.created_at'))
            ->when(! $now, fn ($q) => $q->where('link_jobs.next_at', '<=', now()))->orderBy('link_jobs.next_at')->limit(300)->pluck('link_jobs.id')->map(fn (mixed $id): string => (string) $id)->all());
    }

    /** What is paid? Asking twice changes nothing: the number of the answer makes it count once. */
    public function outcome(string $id, Centre $centre): bool
    {
        $job = LinkJob::query()->lockForUpdate()->findOrFail($id);
        $link = $this->works($centre) ? $this->connections->proven('claims') : null;

        if ($link === null || $job->state !== 'done') {
            return false;
        }

        $job->update(['next_at' => now()->addMinutes($this->rules->answers['lookMinutes'])]);

        try {
            $said = $this->timed($job, 'answer', fn (): ?array => $this->catalogue->claims($link->service)->outcome($link->keys, $job->id), fn (?array $a): string => $a === null ? 'new' : 'yes');
        } catch (SendFailed) {
            return false;
        }

        return $said !== null && $this->answers->fromLink((string) $job->claim_id, $said, "{$job->id}:{$said['number']}", $centre);
    }

    /** For HQ, also when nothing was sent for a long time. */
    public function look(Centre $centre): void
    {
        $link = $this->on($centre) ? $this->connections->own('claims') : null;

        if ($link !== null || LinkState::query()->whereKey($centre->id)->exists()) {
            $this->tell($centre, $link, $link !== null && $link->active && $link->test_ok === true && $this->alive($link));
        }
    }

    private function question(LinkJob $job, ClaimService $service, Connection $link, Centre $centre): void
    {
        $patient = Patient::query()->withoutGlobalScope('real')->findOrFail($job->patient_id);
        $aid = $patient->medical_aid;

        if ($aid === null) {
            $job->update(['state' => 'stopped', 'done_at' => now()]);

            return;
        }

        $about = ['scheme' => $aid['scheme'], 'plan' => $aid['plan'], 'member' => $aid['member'], 'dependant' => $aid['dependant'], 'born' => $patient->birth_date, 'practice' => $this->numbers->typed()['centre']];
        $said = $this->timed($job, 'ask', fn (): array => $service->member($link->keys, $job->id, $about), fn (?array $a): string => ($a['active'] ?? '') === 'yes' ? 'yes' : 'no');
        BenefitCheck::create(['patient_id' => $patient->id, 'day' => Country::of($centre->country)->today()->toDateString(), 'way' => 'link', 'active' => $said['active'], 'left_over' => $said['left'], 'cents' => $said['cents'], 'words' => ['reference' => $said['reference'], 'words' => ''], 'member' => ClaimCheck::membership($aid), 'asked_by' => $job->asked_by, 'key' => $job->id]);
        $job->update(['state' => 'done', 'done_at' => now(), 'note' => null]);
    }

    private function claim(LinkJob $job, Claim $claim, ClaimService $service, Connection $link, Centre $centre): void
    {
        $verdict = fn (?array $a): string => $a === null ? 'new' : ($a['accepted'] ? 'yes' : 'no');
        // After a try without an answer, first ask what became of it.
        $said = $job->tries === 1 ? null : $this->timed($job, 'status', fn (): ?array => $service->status($link->keys, $job->id), $verdict);

        if ($said === null && ClaimPerson::query()->where('patient_id', $job->patient_id)->first()?->agreed !== true) {
            // The patient changed the answer before it arrived.
            $job->update(['state' => 'stopped', 'done_at' => now()]);
            $this->desk->withdrawn($claim);

            return;
        }

        $said ??= $this->timed($job, 'send', fn (): array => $service->send($link->keys, $job->id, $claim->packet ?? []), $verdict);
        $job->update(['state' => $said['accepted'] ? 'done' : 'refused', 'answer' => $said, 'done_at' => now(), 'note' => null]);
        $this->desk->answered($claim, $said, $centre);
    }

    private function takeOut(LinkJob $job, Claim $claim, ClaimService $service, Connection $link): void
    {
        $sent = $this->sent($claim) ?? throw new Refusal('This claim did not go through the link.');
        $said = $this->timed($job, 'back', fn (): array => $service->takeBack($link->keys, $sent->id), fn (?array $a): string => ($a['accepted'] ?? false) === true ? 'yes' : 'no');
        $job->update(['state' => $said['accepted'] ? 'done' : 'refused', 'answer' => $said, 'done_at' => now(), 'note' => null]);
        ClaimLine::create(['claim_id' => $claim->id, 'words' => $said['accepted'] ? "Taken back at the medical aid. Reference {$said['reference']}" : "Not taken back: {$said['reason']}", 'actor' => 'The medical aid']);
    }

    /**
     * @template T of array<string, mixed>|null
     *
     * @param  Closure(): T  $call
     * @param  Closure(array<string, mixed>|null): string  $verdict
     * @return T
     */
    private function timed(LinkJob $job, string $what, Closure $call, Closure $verdict): ?array
    {
        $from = hrtime(true);
        $write = fn (string $result) => LinkCall::create(['job_id' => $job->id, 'what' => $what, 'result' => $result, 'ms' => intdiv(hrtime(true) - $from, 1_000_000)]);

        try {
            $said = $call();
        } catch (SendFailed $failed) {
            $write($failed->later ? 'silent' : 'failed');

            throw $failed;
        }

        $write($verdict($said));

        return $said;
    }

    private function later(LinkJob $job, SendFailed $failed): void
    {
        $tries = $job->tries;
        $minutes = $this->rules->linkMinutes;
        // Wrong keys need a person. The job waits, and is not counted as a try.
        $failed->later
            ? $job->update(['note' => $failed->getMessage(), ...($tries > count($minutes) ? ['state' => 'lost', 'done_at' => now()] : ['next_at' => now()->addMinutes($minutes[$tries - 1])])])
            : $job->update(['tries' => $tries - 1, 'note' => $failed->getMessage(), 'next_at' => now()->addMinutes(15)]);
    }

    private function needs(Patient $patient, Centre $centre): bool
    {
        $aid = $patient->medical_aid;
        $from = Country::of($centre->country)->today()->subDays($this->rules->checkDays)->toDateString();

        return $aid !== null && ! $patient->unchecked && $this->isOpen($aid['scheme']) && ! LinkJob::query()->where(['kind' => 'ask', 'patient_id' => $patient->id, 'state' => 'waiting'])->exists()
            && ! BenefitCheck::query()->where('patient_id', $patient->id)->where('day', '>=', $from)->get()->contains(fn (BenefitCheck $b): bool => $b->member === ClaimCheck::membership($aid));
    }

    private function line(string $kind, Patient $patient, ?Claim $claim, string $why, Centre $centre, ?StaffMember $by, ?string $batch = null): void
    {
        $job = LinkJob::create(['batch_id' => $batch, 'kind' => $kind, 'patient_id' => $patient->id, 'claim_id' => $claim?->id, 'why' => $why, 'next_at' => now(), 'asked_by' => $by?->id]);
        CarryLinkJob::dispatch($centre->id, $job->id)->afterCommit();
    }

    private function alive(Connection $link): bool
    {
        try {
            $this->catalogue->claims($link->service)->test($link->keys);

            return true;
        } catch (SendFailed|Refusal) {
            return false;
        }
    }

    private function tell(Centre $centre, ?Connection $link, bool $ok): void
    {
        $row = LinkState::query()->find($centre->id) ?? new LinkState(['for_centre_id' => $centre->id, 'service' => $link->service ?? 'none']);
        $count = fn (string $state): int => LinkJob::query()->where('state', $state)->when($state === 'lost', fn ($q) => $q->where('kind', 'send'))->count();
        $row->fill([
            'state' => $link === null || ! $link->active ? 'off' : ($ok ? 'works' : 'down'), 'service' => $link->service ?? $row->service,
            'worked_at' => $ok ? now() : $row->worked_at, 'down_since' => $ok || $link === null || ! $link->active ? null : ($row->down_since ?? now()), 'waiting' => $count('waiting'), 'lost' => $count('lost'),
        ])->save();
    }

    private function mustBegin(Centre $centre): void
    {
        $this->mustWork($centre);
        $this->begins($centre) || throw new Refusal('HQ has not opened your centre for real claims yet. Send it by hand, as before. What is missing stands on the page of the link.');
    }

    private function mustWork(Centre $centre): void
    {
        $this->works($centre) || throw new Refusal('The link to the medical aids is not connected. The owner does it under Integrations.');
    }
}
