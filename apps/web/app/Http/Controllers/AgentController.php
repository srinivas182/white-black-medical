<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Agents\Agent;
use App\Agents\AgentPages;
use App\Agents\Agents;
use App\Agents\AgentVisits;
use App\Agents\ShareLibrary;
use App\Online\PayLinks;
use App\Website\Website;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as FileResponse;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/** The link that an agent gives away, joining, and the own pages of an agent. */
final class AgentController extends Controller
{
    /** Kept until this person has signed in and answered. */
    private const string BROUGHT = 'agent_brought';

    public function __construct(private readonly Agents $agents, private readonly AgentPages $pages) {}

    /** Counts the visit and goes on to the website. A link that does not work any more still leads there. */
    public function link(Request $request, string $code, AgentVisits $visits, ShareLibrary $library): RedirectResponse|FileResponse
    {
        $agent = $this->agents->byCode($code);
        $page = collect(Website::book()['pages'])->firstWhere('key', $request->query('to'));

        // A chat or a social network asks for a headline and a picture, and shows them under the message.
        if ($agent !== null && AgentVisits::isMachine($request)) {
            $key = $request->query('p');
            $post = is_string($key) ? $library->post($key) : null;

            return response()->view('agent-link', ['title' => $post['title'] ?? 'One system for your practice', 'text' => $post['text'] ?? 'Diary, files, queue and bills in one place.', 'picture' => asset('site/share/'.($post['for'] ?? 'everybody').'.jpg'), 'to' => url($page['path'] ?? '/')]);
        }

        $answer = redirect($page['path'] ?? '/');
        $cookie = $agent === null ? null : $visits->came($request, $agent);

        return $cookie === null ? $answer : $answer->withCookie($cookie);
    }

    public function begin(Request $request): Response|RedirectResponse
    {
        abort_unless($this->agents->isThere(), 404);

        if ($this->agents->of($this->account($request)) !== null) {
            return to_route('agent.home');
        }

        $by = $this->brought($request);

        return Inertia::render('agent/Begin', ['from' => $by === null ? null : explode(' ', $by->name)[0]]);
    }

    public function join(Request $request): RedirectResponse
    {
        abort_unless($this->agents->isThere(), 404);
        $said = $request->validate(['name' => ['required', 'string', 'max:120', 'regex:/\p{L}/u'], 'town' => ['required', 'string', 'max:80', 'regex:/\p{L}/u'], 'rules' => ['accepted'], 'alone' => ['nullable', 'boolean']],
            ['name.*' => 'Type your name.', 'town.*' => 'Type your town or suburb.', 'rules.*' => 'Read the rules and say yes to them.']);
        $this->agents->join($this->account($request), trim($said['name']), trim($said['town']), $request->boolean('alone') ? null : $this->brought($request));
        $request->session()->forget(self::BROUGHT);

        return to_route('agent.home')->with('message', $this->done('You are an agent', 'Your link works now. Send it to a practice that you know.'));
    }

    public function home(Request $request): Response
    {
        $me = $this->me($request);
        $page = $this->pages->home($me);

        return Inertia::render('agent/Home', [...$this->pages->frame($me), 'page' => $page, 'picture' => $page['link'] === null ? null : PayLinks::picture("{$page['link']}?w=qr")]);
    }

    public function library(Request $request, ShareLibrary $library): Response
    {
        $me = $this->me($request);
        $kind = $request->query('for');
        $kind = is_string($kind) && in_array($kind, array_column($library->kinds(), 'key'), true) ? $kind : 'everybody';

        return Inertia::render('agent/Library', [...$this->pages->frame($me), 'link' => $me->off_at === null ? route('agent.link', $me->code) : null, 'page' => $library->forAgent($me, $kind)]);
    }

    public function team(Request $request): Response
    {
        $me = $this->me($request);

        return Inertia::render('agent/Team', [...$this->pages->frame($me), 'page' => $this->pages->team($me), 'invite' => $me->off_at === null ? route('site.agents', ['by' => $me->code]) : null]);
    }

    public function money(Request $request): Response
    {
        $me = $this->me($request);

        return Inertia::render('agent/Money', [...$this->pages->frame($me), 'page' => $this->pages->money($me)]);
    }

    public function bank(Request $request): RedirectResponse
    {
        $request->merge(['account' => preg_replace('/[\s-]/', '', $request->string('account')->toString()), 'branch' => preg_replace('/[\s-]/', '', $request->string('branch')->toString())]);
        $said = $request->validate(['holder' => ['required', 'string', 'max:120', 'regex:/\p{L}/u'], 'bank' => ['required', 'string', 'max:80', 'regex:/\p{L}/u'], 'branch' => ['required', 'regex:/^\d{4,11}$/'], 'account' => ['required', 'regex:/^\d{6,20}$/']],
            ['holder.*' => 'Type the name that the bank has.', 'bank.*' => 'Type the name of the bank.', 'branch.*' => 'Type the branch code, numbers only.', 'account.*' => 'Type the number of the account, 6 to 20 numbers.']);
        $this->agents->bank($this->me($request), ['holder' => trim($said['holder']), 'bank' => trim($said['bank']), 'branch' => $said['branch'], 'account' => $said['account']]);

        return to_route('agent.money')->with('message', $this->done('Your bank account is saved', 'It waits 3 days before money goes there. That protects you if somebody has your phone.'));
    }

    private function brought(Request $request): ?Agent
    {
        $code = $request->session()->get(self::BROUGHT);

        return is_string($code) ? $this->agents->byCode($code) : null;
    }

    private function me(Request $request): Agent
    {
        $me = $request->attributes->get(Agent::class);

        return $me instanceof Agent ? $me : throw new RuntimeException('No agent is open.');
    }
}
