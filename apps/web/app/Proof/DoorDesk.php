<?php

declare(strict_types=1);

namespace App\Proof;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Exchange\ExchangeRules;
use App\Refusal;
use App\Scripts\ScriptCode;
use Illuminate\Support\Facades\DB;

/** Lets one named person look at the papers of one claim, for some days. Link and code go two different ways. */
final readonly class DoorDesk
{
    public function __construct(private ProofRules $rules, private ProofDesk $desk, private AppealDesk $appeals, private ScriptCode $codes, private ExchangeRules $private, private ActivityLog $log) {}

    /**
     * What is ready and not given yet counts as given with this.
     *
     * @param  array{name: string, company: string, days: int}  $said
     * @return array{link: string, code: string} Shown once. We keep only prints of them
     */
    public function open(string $claimId, array $said, Centre $centre, StaffMember $me): array
    {
        return DB::transaction(function () use ($claimId, $said, $centre, $me): array {
            $claim = $this->desk->claim($claimId);
            $claim->state === 'given' || throw new Refusal('This claim is not with a medical aid now.');
            ClaimDoor::query()->where('claim_id', $claim->id)->whereNull('stopped_at')->where('until', '>', now())->count() >= $this->rules->number('mostDoors') && throw new Refusal('Three people can look already. Stop one first.');
            $ask = ClaimAsk::query()->where(['claim_id' => $claim->id, 'state' => 'open'])->lockForUpdate()->first();
            $ask === null || $this->desk->missing($ask) === [] || throw new Refusal($this->desk->missing($ask)[0]);
            $asks = ClaimAsk::query()->where('claim_id', $claim->id)->whereIn('state', ['open', 'given'])->where(fn ($q) => $q->whereNull('agreed')->orWhere('agreed', 'yes'))->pluck('id');
            $papers = ClaimProof::query()->whereIn('ask_id', $asks)->where('state', 'ready')->orderBy('id')->get();
            $appeal = ClaimAppeal::query()->where(['claim_id' => $claim->id, 'step' => 1])->whereIn('state', ['signed', 'given'])->latest()->latest('id')->first();
            $papers->isEmpty() && $appeal === null && throw new Refusal('There is nothing to show yet.');
            [$token, $code] = [bin2hex(random_bytes(20)), $this->codes->fresh()];
            $door = ClaimDoor::create(['claim_id' => $claim->id, 'who' => ['name' => $said['name'], 'company' => $said['company']], 'papers' => $papers->modelKeys(), 'appeal_id' => $appeal?->id, 'code_print' => self::codePrint($code), 'until' => now()->addDays($said['days']), 'made_by' => $me->id]);
            DB::table('claim_door_links')->insert(['fingerprint' => self::linkPrint($token), 'for_centre_id' => $door->centre_id, 'door_id' => $door->id, 'ends_at' => $door->until]);
            $this->desk->line($claim, "{$said['name']} of {$said['company']} can look for {$said['days']} days", $me->name);
            $this->log->centre($me, 'door.open', ['number' => (string) $claim->bill->number, 'company' => $said['company']], patientId: $claim->patient_id);
            $today = $this->desk->today($centre);
            $ask === null || $this->desk->gone($ask, $claim, 'page', $today, $centre, $me);
            $appeal?->state === 'signed' && $this->appeals->leaves($appeal, $claim, 'page', $today, $me);

            return ['link' => route('scheme.enter', $token), 'code' => substr($code, 0, 5).'-'.substr($code, 5)];
        });
    }

    public function stop(string $id, StaffMember $me): string
    {
        return DB::transaction(function () use ($id, $me): string {
            $door = ClaimDoor::query()->lockForUpdate()->findOrFail($id);

            if ($door->stopped_at === null) {
                $door->update(['stopped_at' => now(), 'stopped_why' => 'centre']);
                $claim = $this->desk->claim($door->claim_id);
                $this->desk->line($claim, "{$door->who['name']} cannot look any more", $me->name);
                $this->log->centre($me, 'door.stop', ['number' => (string) $claim->bill->number, 'company' => $door->who['company']], patientId: $claim->patient_id);
            }

            return $door->claim_id;
        });
    }

    public function answer(string $questionId, string $words, StaffMember $me): string
    {
        $this->private->staysHere($words) && throw new Refusal('These words tell something very private. The person who treated writes that into a report.');

        return DB::transaction(function () use ($questionId, $words, $me): string {
            $question = ClaimQuestion::query()->lockForUpdate()->findOrFail($questionId);
            $question->answered_at === null || throw new Refusal('Somebody has answered already.');
            $question->update(['answer' => $words, 'answered_by' => $me->id, 'answered_at' => now()]);

            return ClaimDoor::query()->findOrFail($question->door_id)->claim_id;
        });
    }

    public static function codePrint(string $code): string
    {
        return hash_hmac('sha256', 'claim-code:'.ScriptCode::plain($code), config()->string('app.key'));
    }

    public static function linkPrint(string $token): string
    {
        return hash_hmac('sha256', 'claim-link:'.$token, config()->string('app.key'));
    }
}
