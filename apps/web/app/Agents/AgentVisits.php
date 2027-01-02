<?php

declare(strict_types=1);

namespace App\Agents;

use App\Country\Country;
use App\Identity\Account;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Cookie;

/** Counts who opens the link of an agent. Only numbers for each day: no address, no name and no telephone of the visitor. */
final readonly class AgentVisits
{
    public const string COOKIE = 'told_by';

    /** Programs that open each link to draw a small picture of it, and search engines. They are no people. */
    private const string MACHINES = '/bot|crawl|spider|slurp|preview|facebookexternalhit|facebookcatalog|whatsapp\/|telegram|skype|slack|discord|linkedin|pinterest|embedly|curl|wget|python|java\/|okhttp|go-http/i';

    public function __construct(private AgentRules $rules, private Agents $agents) {}

    public static function isMachine(Request $request): bool
    {
        return preg_match(self::MACHINES, (string) $request->userAgent()) === 1;
    }

    /** Keeps in the browser who told this person, for the day on which it asks to join. */
    public function came(Request $request, Agent $agent): ?Cookie
    {
        $way = $request->query('w');
        $way = is_string($way) && in_array($way, $this->rules->ways, true) ? $way : '';
        $post = $request->query('p');
        $post = is_string($post) && preg_match('/^[a-z0-9-]{1,40}$/', $post) === 1 ? $post : '';
        $me = $request->user();
        $browser = (string) $request->userAgent();

        if (! $request->isMethod('GET') || $browser === '' || self::isMachine($request) || str_contains((string) $request->header('Sec-Purpose'), 'prefetch')) {
            return null;
        }

        // The own click of the agent is no visit.
        if ($me instanceof Account && $me->id === $agent->account_id) {
            return null;
        }

        $seen = "agent_seen.{$agent->id}";
        $today = Country::of($agent->country)->today()->toDateString();
        $new = $request->session()->get($seen) !== $today;
        $request->session()->put($seen, $today);
        $this->count($agent, $way, $post, ['views' => 1, 'people' => $new ? 1 : 0, 'asked' => 0]);

        return cookie(self::COOKIE, "{$agent->code}|{$way}|{$post}", $this->rules->rememberDays * 24 * 60);
    }

    /** @return ?array{agent: Agent, way: string, post: string} */
    public function told(Request $request): ?array
    {
        $said = $request->cookie(self::COOKIE);
        $parts = is_string($said) ? explode('|', $said) : [];
        $agent = count($parts) === 3 ? $this->agents->byCode($parts[0]) : null;

        return $agent === null ? null : ['agent' => $agent, 'way' => $parts[1], 'post' => $parts[2]];
    }

    /** @param  array{agent: Agent, way: string, post: string}  $told */
    public function asked(array $told): void
    {
        $this->count($told['agent'], $told['way'], $told['post'], ['views' => 0, 'people' => 0, 'asked' => 1]);
    }

    /** @param  array{views: int, people: int, asked: int}  $n */
    private function count(Agent $agent, string $way, string $post, array $n): void
    {
        DB::statement('insert into agent_days (agent_id, day, way, post, views, people, asked) values (?, ?, ?, ?, ?, ?, ?) on conflict (agent_id, day, way, post) do update set views = agent_days.views + excluded.views, people = agent_days.people + excluded.people, asked = agent_days.asked + excluded.asked',
            [$agent->id, Country::of($agent->country)->today()->toDateString(), $way, $post, $n['views'], $n['people'], $n['asked']]);
    }
}
