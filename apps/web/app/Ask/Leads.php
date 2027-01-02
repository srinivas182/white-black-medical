<?php

declare(strict_types=1);

namespace App\Ask;

use App\Activity\ActivityLog;
use App\Agents\Agent;
use App\Country\Country;
use App\Identity\HqMember;
use App\Identity\Phone;
use App\Joining\Joining;
use App\Joining\JoinRequest;
use App\Packages\PackageWords;
use App\Prices\Money;
use App\Refusal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/** From a question on the website to an order: who talks, what comes next, and the request that opens the centre. */
final readonly class Leads
{
    public const array KINDS = ['solo-gp', 'centre', 'diagnostics', 'hospital', 'shop', 'other'];

    private const int MINUTES = 30;

    /** So many days can be booked ahead, and not within the next hours. */
    private const int DAYS = 10;

    private const int HOURS_BEFORE = 2;

    public function __construct(private ActivityLog $log) {}

    /** @return array{days: list<int>, from: string, until: string, atOnce: int} */
    public function hours(): array
    {
        $r = DB::table('lead_times')->first();

        return $r === null ? ['days' => [1, 2, 3, 4, 5], 'from' => '09:00', 'until' => '16:00', 'atOnce' => 1]
            : ['days' => array_values(array_map(intval(...), (array) json_decode((string) $r->days, true))), 'from' => (string) $r->from, 'until' => (string) $r->until, 'atOnce' => (int) $r->at_once];
    }

    /** @param  list<int>  $days */
    public function setHours(array $days, string $from, string $until, int $atOnce, HqMember $by): void
    {
        $from < $until || throw new Refusal('The end has to be after the beginning.');
        sort($days);
        DB::table('lead_times')->upsert([['id' => 1, 'days' => json_encode($days), 'from' => $from, 'until' => $until, 'at_once' => $atOnce, 'by' => $by->name, 'updated_at' => now()]], ['id'], ['days', 'from', 'until', 'at_once', 'by', 'updated_at']);
    }

    /** @return list<array{day: string, times: list<string>}> Free times for a talk, as the clock shows in our country. */
    public function times(): array
    {
        $h = $this->hours();
        $country = Country::of(config()->string('platform.country'));
        $now = now($country->timezone);
        $taken = Lead::query()->whereNotNull('meet_at')->where('meet_at', '>=', $now)->whereIn('stage', Lead::OPEN)->pluck('meet_at')->countBy(fn (Carbon $c): string => $c->copy()->setTimezone($country->timezone)->format('Y-m-d H:i'));
        $out = [];

        for ($i = 0; $i < self::DAYS; $i++) {
            $day = $now->copy()->startOfDay()->addDays($i);

            if (! in_array($day->dayOfWeekIso, $h['days'], true)) {
                continue;
            }

            $times = [];
            $end = $day->copy()->setTimeFromTimeString($h['until']);

            for ($t = $day->copy()->setTimeFromTimeString($h['from']); $t->lt($end); $t->addMinutes(self::MINUTES)) {
                $t->gt($now->copy()->addHours(self::HOURS_BEFORE)) && ($taken[$t->format('Y-m-d H:i')] ?? 0) < $h['atOnce'] && $times[] = $t->format('H:i');
            }

            $times === [] || $out[] = ['day' => $day->toDateString(), 'times' => $times];
        }

        return $out;
    }

    /**
     * A second question of the same number joins the open one, and the page says the same. So nobody finds out who has asked before.
     *
     * @param  array{name: string, kind: string, place: string, town: string, units: ?int, words: ?string}  $said
     * @return string|false|null The time of the talk. False: it is taken
     */
    public function fromSite(array $said, Phone $phone, ?string $at, ?Agent $agent): string|false|null
    {
        return DB::transaction(function () use ($said, $phone, $at, $agent): string|false|null {
            DB::select("select pg_advisory_xact_lock(hashtext('leads'))");

            if ($at !== null && ! in_array(substr($at, 11), collect($this->times())->firstWhere('day', substr($at, 0, 10))['times'] ?? [], true)) {
                return false;
            }

            $meet = $at === null ? null : Carbon::parse($at, Country::zone());
            $open = Lead::query()->where('phone_index', $phone->index())->whereIn('stage', Lead::OPEN)->first();

            if ($open === null) {
                Lead::create([...$said, 'phone' => (string) $phone, 'phone_index' => $phone->index(), 'source' => 'site', 'agent_id' => $agent?->id, 'meet_at' => $meet, 'moved_at' => now()]);
            } else {
                $meet === null || $open->update(['meet_at' => $meet]);
                $this->write($open, 'The website', $said['words'] === null || trim($said['words']) === '' ? 'Asked for a talk again.' : "Asked again: {$said['words']}");
            }

            return $at;
        });
    }

    /** @param  array{name: string, kind: string, place: string, town: string, units: ?int, words: ?string}  $said */
    public function add(array $said, Phone $phone, HqMember $by): Lead
    {
        return DB::transaction(function () use ($said, $phone, $by): Lead {
            DB::select("select pg_advisory_xact_lock(hashtext('leads'))");
            $open = Lead::query()->where('phone_index', $phone->index())->whereIn('stage', Lead::OPEN)->first();
            $open === null || throw new Refusal("This phone number is on the list already: number {$open->number}.");

            return Lead::create([...$said, 'phone' => (string) $phone, 'phone_index' => $phone->index(), 'source' => 'hand', 'owner_id' => $by->id, 'moved_at' => now()]);
        });
    }

    public function note(Lead $l, string $words, ?string $next, HqMember $by): void
    {
        DB::transaction(function () use ($l, $words, $next, $by): void {
            $this->write($l, $by->name, $words);
            $l->update(['next_on' => $next, ...($l->owner_id === null ? ['owner_id' => $by->id] : []), ...($l->stage === 'new' ? ['stage' => 'talk', 'moved_at' => now()] : [])]);
        });
    }

    public function take(Lead $l, HqMember $by): void
    {
        $this->open($l)->update(['owner_id' => $by->id]);
        $this->write($l, $by->name, 'Looks after it now.');
    }

    public function move(Lead $l, string $stage, string $why, HqMember $by): void
    {
        DB::transaction(function () use ($l, $stage, $why, $by): void {
            $l = Lead::query()->lockForUpdate()->findOrFail($l->id);
            $l->stage === 'won' && throw new Refusal('The centre is open. Nothing is left to move.');
            $l->stage === 'order' && $stage !== 'lost' && throw new Refusal('The order is under Requests. Go on there.');
            in_array($stage, ['order', 'won'], true) && throw new Refusal('An order is made with the button for it.');
            $stage !== 'lost' || $why !== '' || throw new Refusal('Write why it did not work. We learn from it.');
            $l->update(['stage' => $stage, 'lost_why' => $stage === 'lost' ? $why : null, 'moved_at' => now(), 'next_on' => $stage === 'lost' ? null : $l->next_on]);
            $this->write($l, $by->name, $stage === 'lost' ? "Did not work: {$why}" : 'Now: '.['new' => 'new', 'talk' => 'talking', 'shown' => 'has seen it', 'offer' => 'has the price'][$stage].'.');
            $this->log->hq($by, 'lead.moved', ['number' => (string) $l->number, 'stage' => $stage]);
        });
    }

    /**
     * The customer said yes. It becomes a request to join with everything that is known, and the usual checks open the centre.
     *
     * @param  array{package: string, centre_name: string, town: string, practice_number: ?string}  $said
     */
    public function order(Lead $l, array $said, HqMember $by): void
    {
        DB::transaction(function () use ($l, $said, $by): void {
            $l = Lead::query()->lockForUpdate()->findOrFail($l->id);
            in_array($l->stage, ['won', 'order'], true) && throw new Refusal('This one has its order already.');
            $phone = Phone::from($l->phone);
            app(Joining::class)->ask([...$said, 'contact_name' => $l->name, 'partner_id' => null, 'agent_id' => $l->agent_id], $phone);
            $request = JoinRequest::query()->where('phone_index', $phone->index())->whereIn('stage', JoinRequest::OPEN)->latest()->firstOrFail();
            $l->update(['stage' => 'order', 'join_request_id' => $request->id, 'place' => $said['centre_name'], 'town' => $said['town'], 'lost_why' => null, 'moved_at' => now()]);
            $this->write($l, $by->name, "Said yes. Request {$request->number}.");
            $this->log->hq($by, 'lead.order', ['number' => (string) $l->number, 'request' => $request->id]);
        });
    }

    /** HQ has opened the centre. Whoever joined alone without an order counts as won too. */
    public function opened(JoinRequest $r): void
    {
        foreach (Lead::query()->where(fn ($q) => $q->where('join_request_id', $r->id)->orWhere('phone_index', $r->phone_index))->whereIn('stage', Lead::OPEN)->get() as $l) {
            $l->update(['stage' => 'won', 'join_request_id' => $r->id, 'moved_at' => now(), 'next_on' => null]);
            $this->write($l, 'The program', 'The centre is open.');
        }
    }

    /** New ones without a person, talks of today and everything that is due. */
    public function waiting(): int
    {
        $today = Country::of(config()->string('platform.country'))->today();

        return Lead::query()->whereIn('stage', ['new', 'talk', 'shown', 'offer'])->where(fn ($q) => $q->where('stage', 'new')->orWhere('next_on', '<=', $today->toDateString())->orWhereBetween('meet_at', [$today, $today->copy()->addDay()]))->count();
    }

    /** @return array<string, mixed> */
    public function page(string $show, HqMember $me): array
    {
        $today = Country::of(config()->string('platform.country'))->today();
        $n = Lead::query()->toBase()->selectRaw('stage, count(*)::int as n')->groupBy('stage')->pluck('n', 'stage');
        $rows = Lead::query()->with('owner')->when($show === 'mine', fn ($q) => $q->where('owner_id', $me->id)->whereIn('stage', Lead::OPEN))->when($show === 'open', fn ($q) => $q->whereIn('stage', Lead::OPEN))->when($show === 'done', fn ($q) => $q->whereIn('stage', ['won', 'lost']))
            ->orderByRaw("stage <> 'new'")->orderByRaw('coalesce(meet_at::date, next_on, created_at::date)')->orderByDesc('created_at')->limit(200)->get();
        $since = $today->copy()->subDays(89);
        $old = Lead::query()->where('created_at', '>=', $since);

        return [
            'show' => $show, 'today' => $today->toDateString(), 'hours' => $this->hours(), 'rows' => array_values($rows->map($this->line(...))->all()),
            'stages' => array_combine(Lead::STAGES, array_map(fn (string $s): int => (int) ($n[$s] ?? 0), Lead::STAGES)),
            'talks' => array_values(Lead::query()->with('owner')->whereIn('stage', Lead::OPEN)->where('meet_at', '>=', $today)->orderBy('meet_at')->limit(30)->get()->map($this->line(...))->all()),
            'numbers' => ['waiting' => $this->waiting(), 'open' => array_sum(array_map(fn (string $s): int => (int) ($n[$s] ?? 0), Lead::OPEN)), 'came' => (clone $old)->count(), 'won' => (clone $old)->where('stage', 'won')->count()],
        ];
    }

    /** @return array<string, mixed> */
    public function one(Lead $l, PackageWords $packages): array
    {
        $country = Country::of(config()->string('platform.country'));
        $today = $country->today()->toDateString();
        $agent = $l->agent_id === null ? null : Agent::query()->find($l->agent_id);

        return [...$this->line($l), 'words' => $l->words, 'agent' => $agent === null ? null : ['id' => $agent->id, 'name' => $agent->name], 'why' => $l->lost_why, 'request' => $l->join_request_id, 'today' => $today,
            'notes' => DB::table('lead_notes')->where('lead_id', $l->id)->orderByDesc('id')->limit(100)->get()->map(fn (object $n): array => ['id' => $n->id, 'by' => $n->by, 'words' => Crypt::decryptString($n->words), 'at' => Carbon::parse($n->created_at)->setTimezone($country->timezone)->format('j M, H:i')])->all(),
            'packages' => array_map(fn (array $p): array => ['key' => $p['key'], 'title' => $p['title'], 'per' => $p['per'], 'cents' => $p['cents'], 'price' => Money::text($p['cents'], $country->sign)], $packages->all($today))];
    }

    /** @return array<string, mixed> */
    private function line(Lead $l): array
    {
        $at = $l->meet_at?->copy()->setTimezone(Country::zone());

        return ['id' => $l->id, 'number' => $l->number, 'name' => $l->name, 'phone' => $l->phone, 'place' => $l->place, 'town' => $l->town, 'kind' => $l->kind, 'units' => $l->units, 'stage' => $l->stage, 'source' => $l->agent_id === null ? $l->source : 'agent', 'owner' => $l->owner?->name,
            'meet' => $at === null ? null : ['day' => $at->toDateString(), 'time' => $at->format('H:i')], 'next' => $l->next_on, 'on' => $l->created_at->copy()->setTimezone(Country::zone())->toDateString(), 'still' => (int) $l->moved_at->diffInDays(now())];
    }

    private function open(Lead $l): Lead
    {
        return in_array($l->stage, Lead::OPEN, true) ? $l : throw new Refusal('This one is closed.');
    }

    private function write(Lead $l, string $by, string $words): void
    {
        DB::table('lead_notes')->insert(['lead_id' => $l->id, 'by' => $by, 'words' => Crypt::encryptString($words), 'created_at' => now()]);
    }
}
