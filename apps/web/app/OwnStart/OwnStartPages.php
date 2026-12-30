<?php

declare(strict_types=1);

namespace App\OwnStart;

use App\Activity\Activity;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Joining\JoinRequest;
use App\Packages\Invoices;
use App\Packages\PriceBook;
use App\Start\Practice;
use App\Start\StartGuide;
use App\Start\StartRules;
use App\Tenancy\CentreContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** What the doctor sees while beginning alone, and what HQ sees of all of them. */
final readonly class OwnStartPages
{
    /** The first day with real patients: what somebody did, taken from the log. */
    private const array FIRST_DAY = ['register' => 'patient.registered', 'book' => 'visit.booked', 'note' => 'note.signed', 'bill' => 'bill.made'];

    private const int WEEKS = 8;

    private const int MOST = 200;

    public function __construct(private Beginning $begin, private OwnStartRules $rules, private StartGuide $guide, private Practice $practice, private StartRules $starts, private CentreContext $context, private Invoices $invoices, private PriceBook $prices) {}

    /** @return array<string, mixed> Called inside the centre */
    public function page(Centre $centre, StaffMember $me): array
    {
        $row = OwnStart::query()->findOrFail($centre->id);
        $country = Country::of($centre->country);
        $trying = $centre->status === TryingGate::STATUS;
        $done = $this->guide->look($centre)->done;
        $steps = [
            ['key' => 'prices', 'done' => in_array('prices', $done, true)], ['key' => 'address', 'done' => in_array('address', $done, true)], ['key' => 'hours', 'done' => in_array('hours', $done, true)],
            ['key' => 'practice', 'done' => $row->exercises > 0], ['key' => 'numbers', 'done' => $row->sent_at !== null],
        ];
        $n = count(array_filter($steps, fn (array $s): bool => $s['done']));
        $row->steps === $n || ! $trying || $row->update(['steps' => $n, 'moved_at' => now()]);
        $r = $trying ? $this->begin->request($centre) : null;

        return [
            'trying' => $trying, 'steps' => $steps, 'done' => $n, 'of' => Beginning::STEPS, 'exercises' => ['done' => $row->exercises, 'of' => count($this->starts->tasks), 'begun' => in_array('practice', $done, true)], 'today' => $country->today()->toDateString(), 'keptUntil' => $row->sent_at === null ? $row->kept_until : null,
            'request' => $r === null ? null : ['stage' => $r->stage, 'reason' => $r->reason, 'council' => $r->council_number ?? '', 'practice' => $r->practice_number ?? '', 'practiceHint' => $country->practiceNumberHint, 'sent' => $row->sent_at !== null],
            'freeDays' => $this->rules->now()['freeDays'], 'price' => $this->price($centre, $trying ? $country->today()->startOfMonth()->toDateString() : $this->begin->paysFrom($row, $centre)->toDateString()),
            'free' => $trying || $row->free_until === null ? null : [
                'until' => $row->free_until, 'left' => max(0, (int) $country->today()->diffInDays(Carbon::parse($row->free_until, $country->timezone))), 'days' => $row->free_days, 'paysFrom' => $row->pays_from ?? $this->begin->paysFrom($row, $centre)->toDateString(),
                'answer' => $row->answer, 'by' => $row->answered_by, 'agreed' => $row->price_cents, 'mayAnswer' => $me->isOwner(), 'begun' => $row->pays_from !== null && $row->pays_from <= $country->today()->toDateString(),
            ],
            'firstDay' => $trying ? [] : $this->firstDay($row),
        ];
    }

    /** @return array<string, mixed> For HQ. Names of practices, dates and counts */
    public function board(): array
    {
        $country = Country::here();
        $today = $country->today();
        $since = now()->subDays(90);
        $rows = OwnStart::query()->where(fn ($q) => $q->where('begun_at', '>=', $since)->orWhere(fn ($q) => $q->whereNull('ended_at')->whereNull('answer')))->orderByDesc('begun_at')->limit(self::MOST)->get();
        $centres = Centre::query()->whereKey($rows->modelKeys())->pluck('name', 'id');
        $asks = JoinRequest::query()->whereIn('trying_centre_id', $rows->modelKeys())->orderBy('number')->get()->keyBy('trying_centre_id');
        $list = array_values($rows->map(function (OwnStart $s) use ($centres, $asks, $today): array {
            $r = $asks->get($s->for_centre_id);
            $left = $s->free_until === null ? null : (int) $today->diffInDays(Carbon::parse($s->free_until, $today->getTimezone()), false);
            $state = match (true) {
                $s->ended_at !== null => 'ended', $s->answer === 'yes' => 'stays', $s->answer === 'no' => 'leaves', $s->opened_at !== null => $left < 0 ? 'silent' : 'free',
                $r?->stage === 'refused' => 'refused', $s->sent_at !== null => 'check', default => 'sets'
            };

            return ['id' => $s->for_centre_id, 'name' => (string) $centres->get($s->for_centre_id), 'state' => $state, 'steps' => $s->steps, 'request' => $r?->id, 'begun' => $s->begun_at->copy()->setTimezone($today->getTimezone())->toDateString(), 'quiet' => (int) $s->moved_at->diffInDays(now()), 'left' => $left, 'words' => (string) $s->words];
        })->all());
        $order = ['check' => 0, 'leaves' => 1, 'silent' => 2, 'sets' => 3, 'refused' => 4, 'free' => 5, 'stays' => 6, 'ended' => 7];
        usort($list, fn (array $a, array $b): int => [$order[$a['state']], -$a['quiet']] <=> [$order[$b['state']], -$b['quiet']]);
        $n = OwnStart::query()->toBase()->where('begun_at', '>=', $since)->selectRaw("count(*) as began, count(sent_at) as sent, count(opened_at) as opened, count(*) filter (where answer = 'yes') as stays, percentile_disc(0.5) within group (order by extract(epoch from sent_at - begun_at) / 60) as minutes, percentile_disc(0.5) within group (order by extract(epoch from opened_at - sent_at) / 3600) as hours")->first();
        $weeks = array_map(fn (int $i): Carbon => $today->copy()->startOfWeek()->subWeeks($i), range(self::WEEKS - 1, 0));
        $per = function (string $column) use ($weeks, $country): array {
            $all = OwnStart::query()->toBase()->where($column, '>=', $weeks[0]->copy()->utc())->pluck($column)->countBy(fn (mixed $at): string => Carbon::parse((string) $at)->setTimezone($country->timezone)->startOfWeek()->toDateString());

            return array_map(fn (Carbon $w): int => (int) $all->get($w->toDateString(), 0), $weeks);
        };

        return [
            'rules' => $this->rules->now(), 'closed' => $this->rules->closed(), 'there' => $this->rules->isThere(), 'rows' => $list, 'today' => $today->toDateString(), 'price' => $this->prices->price('package:'.OwnStartRules::PACKAGE, $today->toDateString())['cents'],
            'numbers' => ['asked' => JoinRequest::query()->where('package', OwnStartRules::PACKAGE)->where('created_at', '>=', $since)->count(), 'began' => (int) $n?->began, 'sent' => (int) $n?->sent, 'opened' => (int) $n?->opened, 'stays' => (int) $n?->stays, 'minutes' => $n?->minutes === null ? null : max(1, (int) round((float) $n->minutes)), 'hours' => $n?->hours === null ? null : max(1, (int) round((float) $n->hours))],
            'weeks' => ['labels' => array_map(fn (Carbon $w): string => $w->format('j M'), $weeks), 'began' => $per('begun_at'), 'opened' => $per('opened_at')],
        ];
    }

    /** @return ?array{council: ?string, sent: bool, steps: int, of: int} Beside a request at HQ */
    public function beside(JoinRequest $r): ?array
    {
        $row = $r->trying_centre_id === null ? null : OwnStart::query()->find($r->trying_centre_id);

        return $row === null ? null : ['council' => $r->council_number, 'sent' => $row->sent_at !== null, 'steps' => $row->steps, 'of' => Beginning::STEPS];
    }

    /** @return array{total: int, lines: list<array{title: string, units: int, unit: string, price: int, amount: int}>} */
    private function price(Centre $centre, string $first): array
    {
        $sum = $this->invoices->sum($centre, $first);

        return ['total' => $sum['total'], 'lines' => $sum['lines']];
    }

    /** Called outside any centre, when somebody comes back from practice: from inside one centre nobody can look into another. */
    public function practised(Centre $real, string $accountId): void
    {
        $row = OwnStart::query()->find($real->id);
        $practice = $row === null ? null : Centre::query()->where(['practice_of' => $real->id, 'status' => 'practice'])->first();

        if ($row === null || $practice === null) {
            return;
        }

        $n = $this->context->run($practice->id, function () use ($practice, $accountId): int {
            $me = StaffMember::query()->where('account_id', $accountId)->first();

            return $me === null ? 0 : count(array_filter($this->practice->page($practice, $me)['tasks'], fn (array $t): bool => $t['mine']));
        });
        $n > $row->exercises && $row->update(['exercises' => $n, 'moved_at' => now()]);
    }

    /** @return list<array{key: string, done: bool, minutes: ?int}> Minutes after the opening */
    private function firstDay(OwnStart $row): array
    {
        $first = DB::table((new Activity)->getTable())->whereIn('action', self::FIRST_DAY)->where('created_at', '>=', $row->opened_at)->selectRaw('action, min(created_at) as at')->groupBy('action')->pluck('at', 'action');

        return array_map(fn (string $key, string $action): array => ['key' => $key, 'done' => $first->has($action), 'minutes' => $first->has($action) ? max(1, (int) $row->opened_at?->diffInMinutes(Carbon::parse((string) $first[$action]))) : null], array_keys(self::FIRST_DAY), array_values(self::FIRST_DAY));
    }
}
