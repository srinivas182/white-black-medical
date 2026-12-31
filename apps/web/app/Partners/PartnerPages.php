<?php

declare(strict_types=1);

namespace App\Partners;

use App\Access\RoleBook;
use App\Centres\Centre;
use App\Country\Country;
use App\Identity\HqMember;
use App\Joining\JoinRequest;
use App\Start\CentreStart;
use App\Start\StartRules;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** What a partner and HQ see. Of a centre: the name, and how far it is when its owner agreed. Never a patient, a bill or a person. */
final readonly class PartnerPages
{
    private const int MONTHS = 6;

    /** Nothing has moved for so many days: a call helps. */
    private const int QUIET = 7;

    public function __construct(private PartnerFees $fees, private StartRules $steps, private RoleBook $roles) {}

    /** @return array<string, mixed> */
    public function frame(PartnerPerson $me): array
    {
        $p = $me->partner;

        return ['partner' => ['id' => $p->id, 'name' => $p->name, 'ended' => $p->off_at !== null], 'me' => ['id' => $me->id, 'name' => $me->name, 'lead' => $me->leads()],
            'asks' => $me->leads() ? $this->terms($p)->filter(fn (PartnerTerm $t): bool => $t->state() === 'partner')->count() : 0];
    }

    /** @return array<string, mixed> */
    public function home(Partner $p): array
    {
        $centres = $this->centres($p);
        $asked = JoinRequest::query()->where('partner_id', $p->id)->whereIn('stage', JoinRequest::OPEN)->oldest()->limit(100)->get();

        return [
            'link' => $p->off_at === null ? route('join', ['by' => $p->code]) : null, 'centres' => $centres, 'aim' => $this->aim($p),
            'asked' => array_values($asked->map(fn (JoinRequest $r): array => ['number' => $r->number, 'name' => $r->centre_name, 'town' => $r->town, 'stage' => $r->stage, 'on' => $this->date($r->created_at)])->all()),
            'numbers' => ['centres' => count(array_filter($centres, fn (array $c): bool => ! $c['ended'])), 'asked' => $asked->count(), 'quiet' => count(array_filter($centres, fn (array $c): bool => ($c['far']['quiet'] ?? 0) >= self::QUIET && ! $c['far']['ready']))],
            'months' => $this->months(PartnerCentre::query()->where('partner_id', $p->id)->pluck('since')),
        ];
    }

    /** @return array<string, mixed> */
    public function talks(Partner $p): array
    {
        $rows = PartnerTalk::query()->where('partner_id', $p->id)->orderByRaw("state = 'no', next_on asc nulls last, updated_at desc")->limit(300)->get();
        $n = PartnerTalk::query()->toBase()->where('partner_id', $p->id)->selectRaw('state, count(*) as n')->groupBy('state')->pluck('n', 'state');

        return ['today' => $today = Country::of($p->country)->today()->toDateString(), 'counts' => array_combine(PartnerTalk::STATES, array_map(fn (string $s): int => (int) ($n[$s] ?? 0), PartnerTalk::STATES)),
            'due' => PartnerTalk::query()->where('partner_id', $p->id)->where('state', '<>', 'no')->where('next_on', '<=', $today)->count(),
            'talks' => array_values($rows->map(fn (PartnerTalk $t): array => ['id' => $t->id, 'name' => $t->name, 'town' => $t->town, 'state' => $t->state, 'note' => $t->note, 'next' => $t->next_on, 'by' => $t->by, 'on' => $this->date($t->updated_at)])->all())];
    }

    /** @return array<string, mixed> */
    public function money(Partner $p): array
    {
        $papers = PartnerPaper::query()->where('partner_id', $p->id)->orderByDesc('number')->limit(60)->get();
        $months = $this->span();

        return [
            'open' => $this->fees->open($p), 'today' => Country::of($p->country)->today()->toDateString(),
            'terms' => array_values($this->terms($p)->map(fn (PartnerTerm $t): array => ['id' => $t->id, 'from' => $t->from_month, 'percent' => $t->percent, 'once' => $t->once_cents, 'months' => $t->months, 'target' => $t->target, 'words' => $t->words, 'state' => $t->state(), 'made' => $this->date($t->created_at), 'yes' => $t->yes_at === null ? null : ['by' => (string) $t->yes_by, 'on' => $this->date($t->yes_at)], 'why' => $t->off_why])->all()),
            'papers' => array_values($papers->map(fn (PartnerPaper $x): array => ['id' => $x->id, 'number' => $x->number, 'on' => $this->date($x->created_at), 'total' => $x->total_cents, 'paid' => $x->paid_on, 'lines' => $x->lines])->all()),
            'paid' => (int) PartnerPaper::query()->where('partner_id', $p->id)->whereNotNull('paid_on')->sum('total_cents'),
            'months' => ['labels' => array_map(fn (Carbon $m): string => $m->format('M'), $months), 'values' => array_map(fn (Carbon $m): int => (int) $papers->filter(fn (PartnerPaper $x): bool => $x->created_at->copy()->setTimezone($m->timezone)->isSameMonth($m))->sum('total_cents'), $months)],
        ];
    }

    /** @return list<array{id: string, name: string, phone: string, role: string, state: string}> */
    public function people(Partner $p): array
    {
        return array_values(PartnerPerson::query()->where('partner_id', $p->id)->where('state', '<>', 'stopped')->orderBy('invited_at')->orderBy('id')->get()
            ->map(fn (PartnerPerson $x): array => ['id' => $x->id, 'name' => $x->name, 'phone' => $x->phone, 'role' => $x->role, 'state' => $x->state === 'invited' && ! $x->mayEnter() ? 'over' : $x->state])->all());
    }

    /** @return array<string, mixed> */
    public function hq(): array
    {
        $partners = Partner::query()->orderByRaw('off_at is not null')->orderBy('name')->limit(300)->get();
        $n = PartnerCentre::query()->toBase()->whereNull('ended_at')->selectRaw('partner_id, count(*) as n')->groupBy('partner_id')->pluck('n', 'partner_id');
        $rows = array_values($partners->map(function (Partner $p) use ($n): array {
            $open = $this->fees->open($p);
            $terms = $this->terms($p)->map(fn (PartnerTerm $t): string => $t->state());

            return ['id' => $p->id, 'name' => $p->name, 'town' => $p->town, 'ended' => $p->off_at !== null, 'centres' => (int) ($n[$p->id] ?? 0), 'aim' => $this->aim($p), 'open' => $open['total'],
                'unpaid' => (int) PartnerPaper::query()->where('partner_id', $p->id)->whereNull('paid_on')->sum('total_cents'),
                'next' => match (true) {
                    $terms->contains('hq') => 'agree', $terms->contains('partner') => 'partner', ! $terms->contains('yes') && $p->off_at === null => 'terms', default => ''
                }];
        })->all());

        return ['partners' => $rows, 'numbers' => ['partners' => count(array_filter($rows, fn (array $r): bool => ! $r['ended'])), 'centres' => (int) $n->sum(), 'open' => array_sum(array_column($rows, 'open')), 'unpaid' => array_sum(array_column($rows, 'unpaid'))],
            'months' => $this->months(PartnerCentre::query()->where('since', '>=', $this->span()[0])->pluck('since'))];
    }

    /** @return array<string, mixed> */
    public function one(Partner $p, HqMember $me): array
    {
        $terms = $this->terms($p)->keyBy('id');
        $papers = PartnerPaper::query()->where('partner_id', $p->id)->get()->keyBy('id');
        $money = $this->money($p);

        return [
            'partner' => ['id' => $p->id, 'name' => $p->name, 'town' => $p->town, 'since' => $this->date($p->created_at), 'ended' => $p->off_at === null ? null : ['on' => $this->date($p->off_at), 'by' => (string) $p->off_by, 'why' => (string) $p->off_why]],
            ...$this->home($p), 'people' => $this->people($p), 'talks' => $this->talks($p)['counts'], 'money' => [...$money,
                // Whoever wrote it does not agree to it, and does not pay it.
                'terms' => array_map(fn (array $t): array => [...$t, 'by' => $terms->get($t['id'])?->made_by, 'mine' => $terms->get($t['id'])?->made_id === $me->id], $money['terms']),
                'papers' => array_map(fn (array $x): array => [...$x, 'by' => $papers->get($x['id'])?->made_by, 'paidBy' => $papers->get($x['id'])?->paid_by, 'mine' => $papers->get($x['id'])?->made_id === $me->id], $money['papers']),
            ],
        ];
    }

    /**
     * On the page with the package of a centre.
     *
     * @return ?array{name: string, since: string, shares: bool}
     */
    public function ofCentre(Centre $centre): ?array
    {
        $link = app(Partners::class)->isThere() ? PartnerCentre::query()->with('partner')->whereNull('ended_at')->find($centre->id) : null;

        return $link === null ? null : ['name' => $link->partner->name, 'since' => $this->date($link->since), 'shares' => $link->shares_at !== null];
    }

    /** @return list<array{id: string, name: string, since: string, open: bool, ended: bool, far: ?array{package: string, done: int, of: int, step: ?string, ready: bool, came: bool, quiet: int}}> */
    private function centres(Partner $p): array
    {
        $links = PartnerCentre::query()->with('centre')->where('partner_id', $p->id)->orderByRaw('ended_at is not null')->orderByDesc('since')->limit(500)->get();
        $starts = CentreStart::query()->whereKey($links->whereNotNull('shares_at')->pluck('for_centre_id'))->get()->keyBy('for_centre_id');
        $steps = array_column($this->steps->steps, 'title', 'key');

        return array_values($links->map(function (PartnerCentre $l) use ($starts, $steps): array {
            $s = $starts->get($l->for_centre_id);
            $gone = array_unique([...($s->done ?? []), ...($s->skipped ?? [])]);
            $left = array_diff_key($steps, array_flip($gone));

            return ['id' => $l->for_centre_id, 'name' => $l->centre->name, 'since' => $this->date($l->since), 'open' => $l->centre->status === 'active', 'ended' => $l->ended_at !== null,
                'far' => $l->shares_at === null ? null : ['package' => $this->roles->packageTitle($l->centre->package), 'done' => count($steps) - count($left), 'of' => count($steps), 'step' => array_values($left)[0] ?? null, 'ready' => $s?->ready_at !== null, 'came' => $l->centre->first_opened_at !== null, 'quiet' => (int) ($s->moved_at ?? $l->centre->created_at)->diffInDays(now())]];
        })->all());
    }

    /**
     * New centres in these three months, against what is agreed.
     *
     * @return array{came: int, target: int, until: string}
     */
    private function aim(Partner $p): array
    {
        $today = Country::of($p->country)->today();
        $term = $this->terms($p)->filter(fn (PartnerTerm $t): bool => $t->state() === 'yes' && $t->from_month <= $today->toDateString())->sortBy(fn (PartnerTerm $t): string => $t->from_month.$t->yes_at?->format('U.u'))->last();

        return ['came' => PartnerCentre::query()->where('partner_id', $p->id)->where('since', '>=', $today->copy()->startOfQuarter())->count(), 'target' => $term->target ?? 0, 'until' => $today->copy()->endOfQuarter()->toDateString()];
    }

    /** @return Collection<int, PartnerTerm> */
    private function terms(Partner $p): Collection
    {
        return PartnerTerm::query()->where('partner_id', $p->id)->orderByDesc('created_at')->orderByDesc('id')->limit(40)->get()->toBase();
    }

    /** @return non-empty-list<Carbon> */
    private function span(): array
    {
        return array_map(fn (int $back): Carbon => now(Country::zone())->startOfMonth()->subMonths($back), range(self::MONTHS - 1, 0));
    }

    /**
     * @param  Collection<int, Carbon>  $days
     * @return array{labels: list<string>, values: list<int>}
     */
    private function months(Collection $days): array
    {
        $months = $this->span();

        return ['labels' => array_map(fn (Carbon $m): string => $m->format('M'), $months), 'values' => array_map(fn (Carbon $m): int => $days->filter(fn (Carbon $d): bool => $d->copy()->setTimezone($m->timezone)->isSameMonth($m))->count(), $months)];
    }

    private function date(Carbon $at): string
    {
        return $at->copy()->setTimezone(Country::zone())->toDateString();
    }
}
