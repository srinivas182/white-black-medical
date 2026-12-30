<?php

declare(strict_types=1);

namespace App\Proof;

use App\Activity\ActivityLog;
use App\Care\CareBook;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Claims\Claim;
use App\Claims\ClaimAnswer;
use App\Claims\ClaimAnswers;
use App\Claims\ClaimCheck;
use App\Claims\ClaimDesk;
use App\Claims\ClaimLine;
use App\Claims\ClaimNumbers;
use App\Claims\ClaimPacket;
use App\Country\Country;
use App\Exchange\ExchangeRules;
use App\Lab\LabResult;
use App\Lab\LabWork;
use App\Look\Looks;
use App\Messages\Messenger;
use App\Patients\Deaths;
use App\Patients\Patient;
use App\Refusal;
use App\Scripts\Prescription;
use App\Start\PracticeGate;
use App\StayClaims\StayClaimBook;
use App\StayClaims\StayClaimDesk;
use App\StayClaims\StayClaimPapers;
use App\Updates\Updates;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Papers for one claim. The desk writes down what was asked, the person who treated releases each health paper,
 * the patient says yes, and only then something leaves. A paper is a copy of that moment, never a door into the file.
 */
final readonly class ProofDesk
{
    public const string UPDATE = 'proof-pack';

    public function __construct(private ProofRules $rules, private ClaimAnswers $answers, private ClaimDesk $desk, private ClaimPacket $packet, private ClaimNumbers $numbers, private ExchangeRules $private, private Updates $updates, private PracticeGate $practice, private ActivityLog $log, private Messenger $messenger, private Looks $looks) {}

    public function on(Centre $centre): bool
    {
        return $this->answers->on($centre) && $this->updates->has(self::UPDATE, $centre) && ! $this->practice->isHere();
    }

    /** @param  array{day: string, until: string, words: string, kinds: list<string>}  $said */
    public function ask(string $claimId, array $said, Centre $centre, StaffMember $me): ClaimAsk
    {
        return DB::transaction(function () use ($claimId, $said, $centre, $me): ClaimAsk {
            $claim = $this->claim($claimId);
            $claim->state === 'given' || throw new Refusal('This claim is not with a medical aid now.');
            ClaimAsk::query()->where(['claim_id' => $claim->id, 'state' => 'open'])->exists() && throw new Refusal('Something is asked for already. Finish that first.');
            $said['day'] > $this->today($centre) && throw new Refusal('This day has not come yet.');
            $answer = ClaimAnswer::query()->find($claim->answer_id);
            $ask = ClaimAsk::create(['claim_id' => $claim->id, 'answer_id' => $answer?->kind === 'needs' && $answer->confirmed_at === null ? $answer->id : null, 'day' => $said['day'], 'until' => $said['until'], 'words' => $said['words'], 'state' => 'open', 'made_by' => $me->id]);

            array_diff($said['kinds'], $this->rules->kinds($this->ofStay($claim, $centre))) === [] || throw new Refusal('This claim has no such paper.');

            foreach (array_keys($this->rules->papers) as $kind) {
                if (! in_array($kind, $said['kinds'], true)) {
                    continue;
                }

                // Nothing about health stands on these more than the medical aid has already.
                $body = $this->rules->isHealth($kind) ? null : ($kind === 'stay' ? app(StayClaimPapers::class)->days($claim, $centre) : ['packet' => $claim->packet ?? $this->packet->make($claim, $centre)]);
                ClaimProof::create(['ask_id' => $ask->id, 'kind' => $kind, 'state' => $body === null ? 'wanted' : 'ready', 'body' => $body, 'done_by' => $body === null ? null : $me->id, 'done_at' => $body === null ? null : now()]);
            }

            $this->line($claim, 'The medical aid asks for: '.implode(', ', array_map(fn (string $k): string => mb_strtolower($this->rules->papers[$k]['title']), $said['kinds'])), $me->name);
            $this->log->centre($me, 'proof.asked', ['number' => (string) $claim->bill->number], patientId: $claim->patient_id);

            return $ask;
        });
    }

    public function drop(string $askId, StaffMember $me): string
    {
        return $this->open($askId, function (ClaimAsk $ask, Claim $claim) use ($me): string {
            $ask->update(['state' => 'gone']);
            $this->line($claim, 'Nothing more is asked for', $me->name);

            return $claim->id;
        });
    }

    /**
     * The person who treated releases one paper.
     *
     * @param  array{words: string, minimum: bool, needed: bool, source: ?string, seen: string}  $said
     */
    public function release(string $proofId, array $said, Centre $centre, StaffMember $me): string
    {
        return $this->paper($proofId, $me, function (ClaimProof $paper, ClaimAsk $ask, Claim $claim) use ($said, $centre, $me): string {
            $body = match ($paper->kind) {
                'report' => $this->report($said, $me), 'result' => $this->result($claim, (string) $said['source'], $said['needed'], $centre), 'script' => $this->script($claim, (string) $said['source']), default => app(StayClaimPapers::class)->make($paper->kind, $claim, (string) $said['source'], $centre),
            };
            // Made by the program: only what this person has read may be released.
            $this->rules->isOfStay($paper->kind) && ! hash_equals(StayClaimPapers::mark($body), $said['seen']) && throw new Refusal('This paper has changed, or you have not read it yet. Read it again, then release it.');
            $said['needed'] || ! $this->private->staysHere((string) json_encode($body, JSON_UNESCAPED_UNICODE)) || throw new Refusal('These words tell something very private. Take them out. If the question cannot be answered without them, tick that they are needed.');
            $paper->update(['state' => 'ready', 'body' => $body, 'why' => null, 'done_by' => $me->id, 'done_at' => now()]);
            // Another paper than the one that the patient has read needs a new yes.
            $ask->update(['agreed' => null, 'agreed_way' => null, 'agreed_at' => null, 'agreed_by' => null]);
            $this->line($claim, "Released: {$this->rules->papers[$paper->kind]['title']}", $me->name);
            $this->log->centre($me, 'proof.released', ['number' => (string) $claim->bill->number, 'paper' => $paper->kind], patientId: $claim->patient_id);

            return $claim->id;
        }, $centre);
    }

    public function refuse(string $proofId, string $why, Centre $centre, StaffMember $me): string
    {
        return $this->paper($proofId, $me, function (ClaimProof $paper, ClaimAsk $ask, Claim $claim) use ($why, $me): string {
            $paper->update(['state' => 'no', 'body' => null, 'why' => $why, 'done_by' => $me->id, 'done_at' => now()]);
            $this->line($claim, "Not given: {$this->rules->papers[$paper->kind]['title']}", $me->name);

            return $claim->id;
        }, $centre);
    }

    /** The patient has read the papers and says yes or no. A no at any time closes the page at once. */
    public function agree(string $askId, bool $yes, string $way, ?StaffMember $me): string
    {
        return DB::transaction(function () use ($askId, $yes, $way, $me): string {
            $ask = ClaimAsk::query()->lockForUpdate()->findOrFail($askId);
            $claim = $this->claim($ask->claim_id);
            $papers = $this->papers($ask);
            $ask->state === 'gone' && throw new Refusal('Nothing is asked for any more.');
            $yes && $ask->state === 'given' && $ask->agreed !== 'no' && throw new Refusal('It is given already.');
            // Nobody at the desk can say yes for somebody who has died. Who may, a health lawyer has to say.
            $yes && Deaths::has($claim->patient_id) && throw new Refusal('This person has died. Papers about health stay here until a health lawyer has said who may agree.');
            $yes && (! $this->hasHealth($papers) || $papers->contains('state', 'wanted')) && throw new Refusal('The papers are not all ready to read yet.');
            $ask->update(['agreed' => $yes ? 'yes' : 'no', 'agreed_way' => $way, 'agreed_at' => now(), 'agreed_by' => $me?->id]);
            // Only the doors that show one of these papers.
            $yes || ClaimDoor::query()->where('claim_id', $claim->id)->whereNull('stopped_at')->get()->filter(fn (ClaimDoor $d): bool => array_intersect($d->papers, $papers->modelKeys()) !== [])->each(fn (ClaimDoor $d) => $d->update(['stopped_at' => now(), 'stopped_why' => 'patient']));
            $this->line($claim, $yes ? 'The patient says yes to the papers' : 'The patient says no to the papers', $me->name ?? 'The patient');
            $me === null || $this->log->centre($me, $yes ? 'proof.yes' : 'proof.no', ['number' => (string) $claim->bill->number], patientId: $claim->patient_id);

            return $claim->id;
        });
    }

    /** Written down after somebody has sent them. By the page that closes it happens by itself. */
    public function give(string $askId, string $way, string $on, Centre $centre, StaffMember $me): string
    {
        return $this->open($askId, function (ClaimAsk $ask, Claim $claim) use ($way, $on, $centre, $me): string {
            ($on > $this->today($centre) || $on < $ask->day) && throw new Refusal('Choose a day between the question and today.');
            $this->missing($ask) === [] || throw new Refusal($this->missing($ask)[0]);
            $this->gone($ask, $claim, $way, $on, $centre, $me);

            return $claim->id;
        });
    }

    /** @return list<string> What still has to happen before anything may leave */
    public function missing(ClaimAsk $ask): array
    {
        $papers = $this->papers($ask);
        $missing = [];
        $papers->contains('state', 'wanted') && $missing[] = 'The person who treated has not looked at every paper yet.';
        $papers->contains('state', 'ready') || $missing[] = 'There is no paper to give.';
        $this->hasHealth($papers) && $ask->agreed !== 'yes' && $missing[] = $ask->agreed === 'no' ? 'The patient said no. Papers about health stay here.' : 'The patient has not said yes yet.';

        return $missing;
    }

    /** Inside a transaction that holds the ask. */
    public function gone(ClaimAsk $ask, Claim $claim, string $way, string $on, Centre $centre, StaffMember $me): void
    {
        $ask->update(['state' => 'given', 'given_way' => $way, 'given_on' => $on, 'given_by' => $me->id]);
        $this->log->centre($me, 'proof.given', ['number' => (string) $claim->bill->number], patientId: $claim->patient_id);
        $words = "Papers given: {$this->rules->giveWays[$way]}";

        // Their question is answered, so the days for their answer begin again.
        if ($ask->answer_id !== null && $claim->answer_id === $ask->answer_id && ClaimAnswer::query()->whereKey($ask->answer_id)->whereNull('confirmed_at')->exists()) {
            $this->answers->more($claim->id, $words, $centre, $me);

            return;
        }

        $this->line($claim, $words, $me->name);
    }

    /** @return Collection<int, ClaimProof> */
    public function papers(ClaimAsk $ask): Collection
    {
        return ClaimProof::query()->where('ask_id', $ask->id)->get();
    }

    /** @param  iterable<ClaimProof>  $papers */
    public function hasHealth(iterable $papers): bool
    {
        foreach ($papers as $p) {
            if ($p->state === 'ready' && $this->rules->isHealth($p->kind)) {
                return true;
            }
        }

        return false;
    }

    /** The claim of a whole stay, where this hospital works with them. */
    public function ofStay(Claim $claim, Centre $centre): bool
    {
        return app(StayClaimDesk::class)->on($centre) && app(StayClaimBook::class)->final($claim) !== null;
    }

    public function mayRelease(Claim $claim, StaffMember $me): bool
    {
        return $this->desk->mayConfirm($claim, $me);
    }

    public function claim(string $id): Claim
    {
        return Claim::query()->with(['bill.lines', 'bill.payments', 'bill.creditNote'])->lockForUpdate()->findOrFail($id);
    }

    public function line(Claim $claim, string $words, string $actor): void
    {
        ClaimLine::create(['claim_id' => $claim->id, 'words' => $words, 'actor' => $actor]);
    }

    public function today(Centre $centre): string
    {
        return Country::of($centre->country)->today()->toDateString();
    }

    /**
     * Results and prescriptions that the person who treated can choose from. Results only when the patient has seen them.
     *
     * @return array{results: list<array{id: string, name: string, day: string}>, scripts: list<array{id: string, name: string, day: string}>, notes: list<array{id: string, name: string, day: string}>}
     */
    public function sources(Claim $claim, Centre $centre): array
    {
        $files = $this->files($claim);
        $zone = Country::of($centre->country)->timezone;

        return [
            'notes' => $this->ofStay($claim, $centre) ? app(StayClaimPapers::class)->notes($claim) : [],
            'results' => array_values(LabWork::query()->whereIn('patient_id', $files)->whereNotNull('shown_id')->latest('shown_at')->latest('id')->limit(20)->get()->map(fn (LabWork $w): array => ['id' => $w->id, 'name' => $w->test, 'day' => $w->came_at->copy()->setTimezone($zone)->toDateString()])->all()),
            'scripts' => array_values(Prescription::query()->whereIn('patient_id', $files)->whereNull('stopped_at')->where('signed', '<>', 'practice')->latest('day')->latest('id')->limit(20)->get()->map(fn (Prescription $s): array => ['id' => $s->id, 'name' => implode(', ', array_column($s->read()['items'], 'name')), 'day' => $s->day])->all()),
        ];
    }

    /**
     * @param  array{words: string, minimum: bool, needed: bool, source: ?string}  $said
     * @return array<string, mixed>
     */
    private function report(array $said, StaffMember $me): array
    {
        mb_strlen($said['words']) >= 20 || throw new Refusal('Write a few sentences that answer the question.');
        $registration = $this->numbers->of([$me->id])['people'][$me->id]['registration'];
        $registration === '' && throw new Refusal('Your registration number has to stand on a report. Somebody who works with claims types it, in the settings of claims.');

        return ['words' => $said['words'], 'minimum' => $said['minimum'], 'person' => $me->name, 'registration' => $registration];
    }

    /** @return array<string, mixed> */
    private function result(Claim $claim, string $id, bool $needed, Centre $centre): array
    {
        $work = LabWork::query()->whereIn('patient_id', $this->files($claim))->whereNotNull('shown_id')->find($id) ?? throw new Refusal('Choose a result that the patient has seen.');
        // Marked as one that needs care, for example a test for HIV.
        $work->careful && ! $needed && throw new Refusal('This result is very private. If the question cannot be answered without it, tick that it is needed.');
        $result = LabResult::query()->findOrFail($work->shown_id);

        return ['test' => $work->test, 'day' => $work->came_at->copy()->setTimezone(Country::of($centre->country)->timezone)->toDateString(), 'values' => array_map(fn (array $v): array => ['name' => $v['name'], 'value' => $v['value'], 'unit' => $v['unit'], 'low' => $v['low'], 'high' => $v['high']], $result->values)];
    }

    /** @return array<string, mixed> Never the code that opens it at a pharmacy, and never the allergies */
    private function script(Claim $claim, string $id): array
    {
        $script = Prescription::query()->whereIn('patient_id', $this->files($claim))->whereNull('stopped_at')->where('signed', '<>', 'practice')->find($id) ?? throw new Refusal('Choose a prescription.');
        $said = $script->read();

        return ['day' => $script->day, 'person' => $said['prescriber']['name'] ?? '', 'items' => array_map(fn (array $i): array => ['name' => trim("{$i['name']} {$i['strength']}"), 'quantity' => trim("{$i['quantity']} {$i['unit']}"), 'how' => $i['how']], $said['items'])];
    }

    /** @return list<string> */
    private function files(Claim $claim): array
    {
        return array_values(array_unique([$claim->patient_id, ...CareBook::files(ClaimCheck::patients(collect([$claim]))[$claim->patient_id])]));
    }

    /** Every paper is decided and one is about health: now the patient can read. */
    private function tell(ClaimAsk $ask, Centre $centre): void
    {
        $papers = $this->papers($ask);

        if ($papers->contains('state', 'wanted') || ! $this->hasHealth($papers)) {
            return;
        }

        $claim = Claim::query()->findOrFail($ask->claim_id);

        // No phone, or no messages: the desk asks when the patient is here.
        try {
            $this->messenger->toPatient('proof_read', ['centre' => $this->looks->of($centre)->messageName(), 'link' => route('me.money')], Patient::query()->findOrFail(ClaimCheck::patients(collect([$claim]))[$claim->patient_id]->id));
        } catch (Refusal) {
        }
    }

    /**
     * @param  callable(ClaimAsk, Claim): string  $work
     */
    private function open(string $askId, callable $work): string
    {
        return DB::transaction(function () use ($askId, $work): string {
            $ask = ClaimAsk::query()->lockForUpdate()->findOrFail($askId);
            $ask->state === 'open' || throw new Refusal('This is finished already.');

            return $work($ask, $this->claim($ask->claim_id));
        });
    }

    /** @param  callable(ClaimProof, ClaimAsk, Claim): string  $work */
    private function paper(string $proofId, StaffMember $me, callable $work, Centre $centre): string
    {
        $paper = ClaimProof::query()->findOrFail($proofId);

        $id = $this->open($paper->ask_id, function (ClaimAsk $ask, Claim $claim) use ($proofId, $me, $work): string {
            $this->mayRelease($claim, $me) || throw new Refusal('Only the person who treated decides about this paper.');
            $paper = ClaimProof::query()->lockForUpdate()->findOrFail($proofId);
            $this->rules->isHealth($paper->kind) || throw new Refusal('This paper is ready already.');

            return $work($paper, $ask, $claim);
        });
        $this->tell(ClaimAsk::query()->findOrFail($paper->ask_id), $centre);

        return $id;
    }
}
