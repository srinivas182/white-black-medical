<?php

declare(strict_types=1);

namespace App\Agents;

use App\Access\HqAbility;
use App\Country\Country;
use App\Identity\HqMember;
use App\Identity\Phone;
use App\Joining\JoinRequest;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** What an agent and HQ see. Of a centre: name, day and if it is open. Never a patient, a bill of a patient or who works there. */
final readonly class AgentPages
{
    private const int DAYS = 30;

    private const int MONTHS = 6;

    private const int PAGE = 20;

    public function __construct(private AgentFees $fees, private AgentRules $rules) {}

    /** @return array<string, mixed> */
    public function frame(Agent $a): array
    {
        return ['me' => ['id' => $a->id, 'name' => $a->name, 'town' => $a->town, 'ended' => $a->off_at !== null]];
    }

    /** @return array<string, mixed> */
    public function home(Agent $a): array
    {
        $today = Country::of($a->country)->today();
        $days = array_map(fn (int $back): string => $today->copy()->subDays($back)->toDateString(), range(self::DAYS - 1, 0));
        $rows = DB::table('agent_days')->where('agent_id', $a->id)->where('day', '>=', $days[0])->selectRaw('day::text as day, sum(views)::int as views, sum(people)::int as people')->groupBy('day')->get()->keyBy('day');
        $count = fn (string $what): array => array_map(fn (string $d): int => (int) ($rows->get($d)->{$what} ?? 0), $days);
        $asked = JoinRequest::query()->where('agent_id', $a->id)->whereIn('stage', JoinRequest::OPEN)->oldest()->limit(100)->get();
        $links = AgentCentre::query()->with('centre')->where('agent_id', $a->id)->orderByRaw('ended_at is not null')->orderByDesc('since')->limit(300)->get();
        $views = $count('views');
        $people = $count('people');

        return [
            'link' => $a->off_at === null ? route('agent.link', $a->code) : null, 'invite' => $a->off_at === null ? route('site.agents', ['by' => $a->code]) : null,
            'numbers' => ['views' => array_sum($views), 'people' => array_sum($people), 'asked' => $this->days($a)->where('day', '>=', $days[0])->sum('asked'), 'centres' => $links->whereNull('ended_at')->count()],
            'days' => ['labels' => array_map(fn (string $d): string => Carbon::parse($d)->format('j M'), $days), 'views' => $views, 'people' => $people],
            'ways' => $this->best($this->days($a), 'way', $days[0]), 'posts' => app(ShareLibrary::class)->forAgent($a, 'everybody')['best'],
            'centres' => array_values($links->map(fn (AgentCentre $l): array => ['id' => $l->for_centre_id, 'name' => $l->centre->name, 'since' => $this->date($l->since), 'open' => $l->centre->status === 'active', 'ended' => $l->ended_at !== null])->all()),
            'asked' => array_values($asked->map(fn (JoinRequest $r): array => ['number' => $r->number, 'name' => $r->centre_name, 'town' => $r->town, 'on' => $this->date($r->created_at)])->all()),
        ];
    }

    /** @return array<string, mixed> */
    public function team(Agent $a): array
    {
        $levels = $this->fees->below($a);
        $plan = $this->plan();
        $n = $levels === [] ? collect() : AgentCentre::query()->toBase()->whereIn('agent_id', array_keys($levels))->whereNull('ended_at')->selectRaw('agent_id, count(*) as n')->groupBy('agent_id')->pluck('n', 'agent_id');
        $most = max($this->rules->open, count($plan->percents));
        $parent = $a->parent_id === null ? null : Agent::query()->find($a->parent_id);
        $rows = [];

        for ($i = 1; $i <= $most; $i++) {
            $ids = array_keys($levels, $i, true);
            $rows[] = ['level' => $i, 'agents' => count($ids), 'centres' => array_sum(array_map(fn (string $id): int => (int) ($n[$id] ?? 0), $ids)), 'percent' => (float) ($plan->percents[$i - 1] ?? 0)];
        }

        $people = Agent::query()->where('parent_id', $a->id)->orderByDesc('created_at')->limit(300)->get();

        return ['levels' => $rows, 'from' => $parent === null ? null : $this->first($parent->name), 'people' => array_values($people->map(fn (Agent $p): array => ['name' => $this->first($p->name), 'town' => $p->town, 'on' => $this->date($p->created_at), 'centres' => (int) ($n[$p->id] ?? 0)])->all())];
    }

    /** @return array<string, mixed> */
    public function money(Agent $a): array
    {
        $papers = AgentPaper::query()->where('agent_id', $a->id)->orderByDesc('number')->limit(60)->get();
        $months = array_map(fn (int $back): Carbon => now(Country::zone())->startOfMonth()->subMonths($back), range(self::MONTHS - 1, 0));
        $waits = $a->bank === null || $a->bankReady($this->rules->bankDays) ? null : $a->bank_at?->copy()->addDays($this->rules->bankDays);
        $plan = $this->plan();

        return [
            'today' => Country::of($a->country)->today()->toDateString(), 'open' => $this->fees->open($a), 'plan' => $this->planRow($plan, null),
            'papers' => array_values($papers->map(fn (AgentPaper $x): array => ['id' => $x->id, 'number' => $x->number, 'on' => $this->date($x->created_at), 'total' => $x->total_cents, 'paid' => $x->paid_on, 'lines' => $x->lines])->all()),
            'paid' => (int) AgentPaper::query()->where('agent_id', $a->id)->whereNotNull('paid_on')->sum('total_cents'),
            'months' => ['labels' => array_map(fn (Carbon $m): string => $m->format('M'), $months), 'values' => array_map(fn (Carbon $m): int => (int) $papers->filter(fn (AgentPaper $x): bool => $x->created_at->copy()->setTimezone($m->timezone)->isSameMonth($m))->sum('total_cents'), $months)],
            'bank' => $a->bank === null ? null : ['words' => "{$a->bank['bank']}, account ending in ".substr($a->bank['account'], -4), 'on' => $this->date($a->bank_at ?? now()), 'waits' => $waits === null ? null : $this->date($waits)],
        ];
    }

    /** @return array<string, mixed> */
    public function hq(string $find, HqMember $me): array
    {
        $find = trim($find);
        // Names are encrypted, so a search needs the code, the town or the phone number.
        $pages = Agent::query()->when($find !== '', fn ($q) => $q->where(fn ($w) => $w->where('code', strtoupper($find))->orWhere('town', 'ilike', '%'.addcslashes($find, '%_\\').'%')
            ->when($this->account($find), fn ($p, string $id) => $p->orWhere('account_id', $id))))->orderByRaw('off_at is not null')->orderByDesc('created_at')->orderBy('id')->paginate(self::PAGE)->withQueryString();
        $ids = array_map(fn (Agent $a): string => $a->id, $pages->items());
        $since = Country::of(config()->string('platform.country'))->today()->subDays(self::DAYS - 1)->toDateString();
        $people = DB::table('agent_days')->whereIn('agent_id', $ids)->where('day', '>=', $since)->selectRaw('agent_id, sum(people)::int as n')->groupBy('agent_id')->pluck('n', 'agent_id');
        $centres = DB::table('agent_centres')->whereIn('agent_id', $ids)->whereNull('ended_at')->selectRaw('agent_id, count(*)::int as n')->groupBy('agent_id')->pluck('n', 'agent_id');
        $unpaid = AgentPaper::query()->with('agent')->whereNull('paid_on')->orderBy('created_at')->orderBy('id')->limit(200)->get();
        $all = AgentPaper::query()->toBase()->selectRaw('coalesce(sum(total_cents) filter (where paid_on is null), 0)::bigint as open, coalesce(sum(total_cents) filter (where paid_on is not null), 0)::bigint as paid')->first();

        return [
            'find' => $find, 'at' => $pages->currentPage(), 'last' => $pages->lastPage(), 'found' => $pages->total(),
            'agents' => array_map(fn (Agent $a): array => ['id' => $a->id, 'name' => $a->name, 'town' => $a->town, 'code' => $a->code, 'ended' => $a->off_at !== null, 'people' => (int) ($people[$a->id] ?? 0), 'centres' => (int) ($centres[$a->id] ?? 0), 'open' => $this->fees->open($a)['total'], 'bank' => $a->bank !== null], $pages->items()),
            'numbers' => ['agents' => Agent::query()->whereNull('off_at')->count(), 'centres' => AgentCentre::query()->whereNull('ended_at')->count(), 'unpaid' => (int) ($all->open ?? 0), 'paid' => (int) ($all->paid ?? 0)],
            'unpaid' => array_values($unpaid->map(fn (AgentPaper $p): array => ['id' => $p->id, 'agent' => $p->agent->name, 'agentId' => $p->agent_id, 'number' => $p->number, 'on' => $this->date($p->created_at), 'total' => $p->total_cents, 'by' => $p->made_by, 'mine' => $p->made_id === $me->id, 'bank' => $me->may(HqAbility::HandleInvoices) ? $p->bank : null])->all()),
            'plans' => array_values(AgentPlan::query()->orderByDesc('created_at')->limit(12)->get()->map(fn (AgentPlan $p): array => $this->planRow($p, $me))->push($this->planRow($this->rules->first(), $me))->all()),
            'today' => Country::of(config()->string('platform.country'))->today()->toDateString(),
        ];
    }

    /** @return array<string, mixed> */
    public function one(Agent $a, HqMember $me): array
    {
        $papers = AgentPaper::query()->where('agent_id', $a->id)->get()->keyBy('id');
        $money = $this->money($a);
        $parent = $a->parent_id === null ? null : Agent::query()->find($a->parent_id);

        return [
            'agent' => ['id' => $a->id, 'name' => $a->name, 'phone' => $a->phone, 'town' => $a->town, 'code' => $a->code, 'since' => $this->date($a->created_at), 'parent' => $parent === null ? null : ['id' => $parent->id, 'name' => $parent->name],
                'ended' => $a->off_at === null ? null : ['on' => $this->date($a->off_at), 'by' => (string) $a->off_by, 'why' => (string) $a->off_why]],
            ...$this->home($a), 'team' => $this->team($a)['levels'],
            'money' => [...$money, 'papers' => array_map(fn (array $x): array => [...$x, 'by' => $papers->get($x['id'])?->made_by, 'paidBy' => $papers->get($x['id'])?->paid_by, 'mine' => $papers->get($x['id'])?->made_id === $me->id], $money['papers'])],
        ];
    }

    /** The plan that counts today. */
    public function plan(): AgentPlan
    {
        return AgentPlan::query()->whereNotNull('second_at')->where('from_month', '<=', Country::of(config()->string('platform.country'))->today()->toDateString())->orderByDesc('from_month')->orderByDesc('second_at')->first() ?? $this->rules->first();
    }

    /** @return array<string, mixed> */
    private function planRow(AgentPlan $p, ?HqMember $me): array
    {
        return ['id' => (string) $p->id, 'from' => $p->from_month, 'percents' => array_map(floatval(...), $p->percents), 'months' => $p->months, 'words' => $p->words, 'state' => $p->exists ? $p->state() : 'yes', 'by' => $me === null ? '' : $p->made_by, 'second' => $me === null ? null : $p->second_by, 'mine' => $p->made_id === $me?->id];
    }

    private function days(Agent $a): Builder
    {
        return DB::table('agent_days')->where('agent_id', $a->id);
    }

    /**
     * @param  'way'  $by
     * @return list<array{key: string, views: int, people: int}>
     */
    private function best(Builder $q, string $by, string $since): array
    {
        return array_values($q->where('day', '>=', $since)->select("{$by} as key")->selectRaw('sum(views)::int as views, sum(people)::int as people')->groupBy($by)->orderByRaw('sum(people) desc, sum(views) desc, 1')->limit(20)->get()
            ->map(fn (object $r): array => ['key' => (string) $r->key, 'views' => (int) $r->views, 'people' => (int) $r->people])->all());
    }

    private function account(string $find): ?string
    {
        try {
            $phone = Phone::from($find);
        } catch (InvalidArgumentException) {
            return null;
        }

        return Agent::query()->join('accounts', 'accounts.id', '=', 'agents.account_id')->where('accounts.phone_index', $phone->index())->value('agents.account_id');
    }

    /** Agents above and below see the first name only. */
    private function first(string $name): string
    {
        return explode(' ', trim($name))[0];
    }

    private function date(Carbon $at): string
    {
        return $at->copy()->setTimezone(Country::zone())->toDateString();
    }
}
