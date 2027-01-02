<?php

declare(strict_types=1);

namespace App\Agents;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Country\Country;
use App\Identity\Account;
use App\Identity\HqMember;
use App\Joining\JoinRequest;
use App\Prices\Money;
use App\Refusal;
use App\Updates\Updates;
use Illuminate\Support\Facades\DB;

/** Agents of HQ: joining is free, one plan for all, papers written by one person and paid by another. */
final readonly class Agents
{
    public const string UPDATE = 'agents';

    /** Without letters and numbers that look alike. */
    private const string LETTERS = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public function __construct(private Updates $updates, private ActivityLog $log, private AgentFees $fees, private AgentRules $rules) {}

    public function isThere(): bool
    {
        return $this->updates->out()->has(self::UPDATE) || $this->updates->rows()->get(self::UPDATE)?->state === 'done';
    }

    public function byCode(string $code): ?Agent
    {
        return $code !== '' && strlen($code) <= 12 && $this->isThere() ? Agent::query()->where('code', strtoupper($code))->whereNull('off_at')->first() : null;
    }

    public function of(Account $account): ?Agent
    {
        return $this->isThere() ? Agent::query()->where('account_id', $account->id)->first() : null;
    }

    /** Free for everybody. Nobody gets anything because of it. */
    public function join(Account $account, string $name, string $town, ?Agent $parent): Agent
    {
        return DB::transaction(function () use ($account, $name, $town, $parent): Agent {
            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["agent:{$account->id}"]);
            $account->hqMember === null || throw new Refusal('You work for HQ. People of HQ cannot be agents.');
            Agent::query()->where('account_id', $account->id)->exists() && throw new Refusal('You are an agent already.');

            return Agent::create(['account_id' => $account->id, 'name' => $name, 'phone' => $account->phone, 'town' => $town, 'country' => config()->string('platform.country'), 'code' => $this->code(), 'parent_id' => $parent?->id, 'agreed_at' => now()]);
        });
    }

    /** @param  array{holder: string, bank: string, branch: string, account: string}  $bank */
    public function bank(Agent $a, array $bank): void
    {
        $a->bank === $bank || $a->update(['bank' => $bank, 'bank_at' => now()]);
    }

    /** What was earned until today stays. The link works no more, and the agents above go on. */
    public function stop(Agent $a, string $why, HqMember $by): void
    {
        DB::transaction(function () use ($a, $why, $by): void {
            $this->alone($a);
            $a->refresh()->off_at === null || throw new Refusal('This agent is stopped already.');
            $a->update(['off_at' => now(), 'off_by' => $by->name, 'off_why' => $why]);
            $this->log->hq($by, 'agent.stopped', ['agent' => $a->code, 'why' => $why]);
        });
    }

    public function endCentre(Agent $a, string $centre, string $why, HqMember $by): void
    {
        $link = AgentCentre::query()->with('centre')->where('agent_id', $a->id)->whereNull('ended_at')->findOrFail($centre);
        $link->update(['ended_at' => now(), 'ended_by' => $by->name, 'ended_why' => $why]);
        $this->log->hq($by, 'agent.centre', ['agent' => $a->code, 'centre' => $link->centre->name, 'why' => $why]);
    }

    /** @param  array{from_month: string, percents: list<float>, months: int, words: string}  $said */
    public function propose(array $said, HqMember $by): void
    {
        DB::transaction(function () use ($said, $by): void {
            $this->plans();
            count($said['percents']) > $this->rules->open && throw new Refusal("Only {$this->rules->open} levels are open. A lawyer has to agree to more.");
            array_sum($said['percents']) > 100 && throw new Refusal('All levels together cannot be more than 100%.');
            $this->early($said['from_month']);
            AgentPlan::query()->whereNull('second_at')->whereNull('off_at')->update(['off_at' => now(), 'off_why' => 'A new one was written']);
            AgentPlan::create([...$said, 'made_id' => $by->id, 'made_by' => $by->name]);
            $this->log->hq($by, 'agent.plan');
        });
    }

    public function agree(string $plan, HqMember $by): void
    {
        DB::transaction(function () use ($plan, $by): void {
            $this->plans();
            $p = $this->waiting($plan);
            $p->made_id === $by->id && throw new Refusal('You wrote it. Somebody else has to agree.');
            $this->early($p->from_month);
            $p->update(['second_id' => $by->id, 'second_by' => $by->name, 'second_at' => now()]);
            $this->log->hq($by, 'agent.agreed');
        });
    }

    public function drop(string $plan, string $why, HqMember $by): void
    {
        DB::transaction(function () use ($plan, $why, $by): void {
            $this->plans();
            $this->waiting($plan)->update(['off_at' => now(), 'off_why' => $why]);
            $this->log->hq($by, 'agent.dropped', ['why' => $why]);
        });
    }

    /** Called when HQ has said yes to a request. Nobody gets a commission for an own practice. */
    public function came(JoinRequest $r, Centre $centre): void
    {
        $agent = $r->agent_id === null ? null : Agent::query()->find($r->agent_id);
        $agent === null || $this->ownPeople($r) || AgentCentre::query()->whereKey($centre->id)->exists()
            || AgentCentre::create(['for_centre_id' => $centre->id, 'agent_id' => $agent->id, 'since' => now()]);
    }

    /** The practice belongs to the agent, or to somebody above who would get a share of it. */
    public function ownPeople(JoinRequest $r): bool
    {
        return $r->agent_id !== null && DB::select('with recursive up as (select id, account_id, parent_id, 1 as level from agents where id = ? union all select a.id, a.account_id, a.parent_id, u.level + 1 from agents a join up u on a.id = u.parent_id where u.level < ?) select 1 from up join accounts on accounts.id = up.account_id where accounts.phone_index = ?', [$r->agent_id, $this->rules->most, $r->phone_index]) !== [];
    }

    /** @param  ?int  $seen  The sum that stood on the page. Another one in between is read first */
    public function paper(Agent $a, ?int $seen, HqMember $by): ?AgentPaper
    {
        return DB::transaction(function () use ($a, $seen, $by): ?AgentPaper {
            // The same lock as for invoices: no payment comes in between.
            DB::select("select pg_advisory_xact_lock(hashtext('hq-invoices'))");
            $this->alone($a);
            $open = $this->fees->open($a->refresh());
            $ready = $a->bankReady($this->rules->bankDays);

            if ($seen === null && ($open['total'] <= 0 || ! $ready)) {
                return null;
            }

            $open['total'] > 0 || throw new Refusal('There is nothing to pay. What is below zero comes off the next paper.');
            $open['total'] === $seen || $seen === null || throw new Refusal('The sum has changed. Look at it again.');
            $a->bank === null && throw new Refusal('This agent has not typed a bank account yet.');
            $ready || throw new Refusal("The bank account is new. It waits {$this->rules->bankDays} days before money goes there.");
            $paper = AgentPaper::create(['agent_id' => $a->id, 'number' => (int) AgentPaper::query()->where('agent_id', $a->id)->max('number') + 1, 'lines' => $open['ready'], 'total_cents' => $open['total'], 'bank' => $a->bank, 'made_id' => $by->id, 'made_by' => $by->name]);
            $this->log->hq($by, 'agent.paper', ['agent' => $a->code, 'amount' => Money::text($open['total'], Country::of($a->country)->sign)]);

            return $paper;
        });
    }

    /**
     * HQ has paid at its own bank. This program sends no money.
     *
     * @param  list<string>  $papers
     */
    public function paid(array $papers, string $day, HqMember $by): int
    {
        return DB::transaction(function () use ($papers, $day, $by): int {
            $rows = AgentPaper::query()->with('agent')->whereKey($papers)->whereNull('paid_on')->orderBy('id')->lockForUpdate()->get();
            $rows->count() === count(array_unique($papers)) || throw new Refusal('One of them is written down already. Look at the page again.');
            $rows->contains(fn (AgentPaper $p): bool => $p->made_id === $by->id) && throw new Refusal('You wrote one of these papers. Somebody else pays it and says so.');

            foreach ($rows as $p) {
                $p->update(['paid_on' => $day, 'paid_id' => $by->id, 'paid_by' => $by->name]);
                $this->log->hq($by, 'agent.paid', ['agent' => $p->agent->code, 'number' => (string) $p->number]);
            }

            return $rows->count();
        });
    }

    /** Before the first centre came a plan may begin now. Afterwards next month at the earliest, so no agent loses what was promised for this month. */
    private function early(string $month): void
    {
        $now = Country::of(config()->string('platform.country'))->today()->startOfMonth();
        $month < $now->toDateString() && throw new Refusal('A plan cannot begin in a month that is over. Write a new one.');
        $month === $now->toDateString() && (AgentPlan::query()->whereNotNull('second_at')->exists() || AgentCentre::query()->exists()) && throw new Refusal('This month has its plan already. The new one can begin next month.');
    }

    private function waiting(string $id): AgentPlan
    {
        $p = AgentPlan::query()->lockForUpdate()->findOrFail($id);

        return $p->state() === 'hq' ? $p : throw new Refusal('This is answered already. Look at the page again.');
    }

    private function plans(): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('agent-plans'))");
    }

    private function alone(Agent $a): void
    {
        DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["agent:{$a->id}"]);
    }

    private function code(): string
    {
        do {
            $code = implode('', array_map(fn (): string => self::LETTERS[random_int(0, strlen(self::LETTERS) - 1)], range(1, 8)));
        } while (Agent::query()->where('code', $code)->exists());

        return $code;
    }
}
