<?php

declare(strict_types=1);

namespace App\Http\Controllers\Hq;

use App\Access\HqAbility;
use App\Agents\Agent;
use App\Agents\AgentPages;
use App\Agents\AgentRules;
use App\Agents\Agents;
use App\Agents\WriteAgentPapers;
use App\Country\Country;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Agents. Sales looks after them and writes the plan, whoever handles invoices agrees and pays. */
final class AgentsController extends HqController
{
    public function index(Request $request, AgentPages $pages): Response
    {
        $this->reads($request);

        return Inertia::render('hq/Agents', [...$this->frame($request), 'may' => $this->mayDo($request), 'page' => $pages->hq(mb_substr($request->string('find')->toString(), 0, 60), $this->me($request))]);
    }

    public function show(Request $request, string $agent, AgentPages $pages): Response
    {
        $this->reads($request);

        return Inertia::render('hq/Agent', [...$this->frame($request), 'may' => $this->mayDo($request), 'page' => $pages->one(Agent::query()->findOrFail($agent), $this->me($request))]);
    }

    public function propose(Request $request, Agents $agents, AgentRules $rules): RedirectResponse
    {
        $this->writes($request);
        $said = $request->validate(['from' => ['required', 'date_format:Y-m'], 'percents' => ['present', 'array', 'max:'.$rules->most], 'percents.*' => ['numeric', 'between:0,100', 'decimal:0,1'], 'months' => ['required', 'integer', 'between:0,120'], 'words' => ['required', 'string', 'min:10', 'max:600']],
            ['from.*' => 'Choose the month.', 'percents.*' => 'Type numbers from 0 to 100, for example 7,5.', 'percents.*.*' => 'Type numbers from 0 to 100, for example 7,5.', 'months.*' => 'Type for how many months of a centre. 0 means as long as it pays.', 'words.*' => 'Write what was discussed, and with whom.']);
        $percents = array_map(floatval(...), array_values($said['percents']));

        while ($percents !== [] && end($percents) === 0.0) {
            array_pop($percents);
        }

        $agents->propose(['from_month' => "{$said['from']}-01", 'percents' => $percents, 'months' => (int) $said['months'], 'words' => trim($said['words'])], $this->me($request));

        return to_route('hq.agents')->with('message', $this->done('The plan is written', 'It counts when somebody who looks after invoices has agreed.'));
    }

    public function agree(Request $request, string $agentplan, Agents $agents): RedirectResponse
    {
        $this->pays($request);
        $agents->agree($agentplan, $this->me($request));

        return to_route('hq.agents')->with('message', $this->done('The plan counts', 'Each agent reads it under Money.'));
    }

    public function drop(Request $request, string $agentplan, Agents $agents): RedirectResponse
    {
        $this->reads($request);
        $agents->drop($agentplan, $this->why($request), $this->me($request));

        return to_route('hq.agents')->with('message', $this->done('It does not count', 'The plan from before goes on.'));
    }

    public function stop(Request $request, string $agent, Agents $agents): RedirectResponse
    {
        $this->writes($request);
        $agents->stop(Agent::query()->findOrFail($agent), $this->why($request), $this->me($request));

        return $this->to($agent, 'The agent is stopped', 'The link leads to the website only. What was earned until today is still paid.');
    }

    public function endCentre(Request $request, string $agent, string $centre, Agents $agents): RedirectResponse
    {
        $this->writes($request);
        $agents->endCentre(Agent::query()->findOrFail($agent), $centre, $this->why($request), $this->me($request));

        return $this->to($agent, 'This centre does not count any more', 'Nothing changes for the centre.');
    }

    public function paper(Request $request, string $agent, Agents $agents): RedirectResponse
    {
        $this->pays($request);
        $seen = (int) $request->validate(['seen' => ['required', 'integer']])['seen'];
        $agents->paper(Agent::query()->findOrFail($agent), $seen, $this->me($request));

        return $this->to($agent, 'The paper is written', 'Now somebody else pays it at the bank.');
    }

    /** One paper for each agent with something to get. It runs in the background, because there can be thousands. */
    public function papers(Request $request): RedirectResponse
    {
        $this->pays($request);
        WriteAgentPapers::dispatch($this->me($request)->id);

        return to_route('hq.agents')->with('message', $this->done('The papers are being written', 'Load the page again in a minute. Agents without a bank account, or with a new one, come next time.'));
    }

    public function paid(Request $request, Agents $agents): RedirectResponse
    {
        $this->pays($request);
        $today = Country::of(config()->string('platform.country'))->today();
        $said = $request->validate(['papers' => ['required', 'array', 'max:200'], 'papers.*' => ['uuid'], 'on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$today->toDateString(), 'after:'.$today->copy()->subYear()->toDateString()]],
            ['papers.*' => 'Choose what the bank has sent.', 'papers.*.*' => 'Choose what the bank has sent.', 'on.*' => 'Choose the day on which the bank sent it.']);
        $n = $agents->paid(array_values($said['papers']), $said['on'], $this->me($request));

        return back()->with('message', $this->done($n === 1 ? 'One paper is written down as paid' : "{$n} papers are written down as paid", 'The agents see the day.'));
    }

    /** @return array{write: bool, pay: bool} */
    private function mayDo(Request $request): array
    {
        return ['write' => $this->me($request)->may(HqAbility::KeepPartners), 'pay' => $this->me($request)->may(HqAbility::HandleInvoices)];
    }

    private function reads(Request $request): void
    {
        abort_unless(app(Agents::class)->isThere(), 404);
        abort_unless($this->me($request)->may(HqAbility::KeepPartners) || $this->me($request)->may(HqAbility::HandleInvoices), 403);
    }

    private function writes(Request $request): void
    {
        $this->reads($request);
        $this->allow($request, HqAbility::KeepPartners);
    }

    private function pays(Request $request): void
    {
        $this->reads($request);
        $this->allow($request, HqAbility::HandleInvoices);
    }

    private function why(Request $request): string
    {
        return trim($request->validate(['why' => ['required', 'string', 'min:3', 'max:300']], ['why.*' => 'Write why. It stays readable.'])['why']);
    }

    private function to(string $agent, string $title, string $text): RedirectResponse
    {
        return to_route('hq.agent', $agent)->with('message', $this->done($title, $text));
    }
}
