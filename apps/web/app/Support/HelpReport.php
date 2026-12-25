<?php

declare(strict_types=1);

namespace App\Support;

use App\Centres\Centre;
use App\Shop\Vendor;
use Illuminate\Support\Carbon;

/** Questions in the shape that screens need. */
final readonly class HelpReport
{
    private const string ZONE = 'Africa/Johannesburg';

    /** @var array<string, array<string, string>> */
    private array $topics;

    public function __construct(string $file)
    {
        /** @var array{topics: array<string, array<string, string>>} $book */
        $book = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        $this->topics = $book['topics'];
    }

    /** @return array<string, string> */
    public function topics(string $kind): array
    {
        return $this->topics[$kind];
    }

    /** @return array<string, mixed> */
    public function mine(Asker $by): array
    {
        return ['kind' => $by->kind, 'topics' => $this->topics($by->kind), 'requests' => array_values($by->requests()->latest('updated_at')->latest('id')->limit(50)->get()->map(fn (HelpRequest $r): array => [...$this->line($r), 'mine' => $r->account_id === $by->account->id])->all())];
    }

    /** @return array<string, mixed> */
    public function thread(HelpRequest $r): array
    {
        return [...$this->line($r), 'page' => $r->page, 'messages' => array_values($r->messages()->get()->map(fn (HelpMessage $m): array => ['id' => $m->id, 'hq' => $m->from_hq, 'by' => $m->author, 'words' => $m->words, 'at' => $this->at($m->created_at)])->all())];
    }

    /** @return array<string, mixed> */
    public function overview(bool $all): array
    {
        $month = now()->subDays(30);
        $open = HelpRequest::query()->where('stage', 'open');
        $oldest = (clone $open)->min('waiting_since');
        $speed = HelpRequest::query()->toBase()->where('first_answer_at', '>=', $month)->selectRaw('percentile_cont(0.5) within group (order by extract(epoch from first_answer_at - created_at)) as s')->value('s');
        $topics = HelpRequest::query()->toBase()->where('created_at', '>=', $month)->selectRaw('kind, topic, count(*) as n')->groupBy('kind', 'topic')->orderByDesc('n')->orderBy('topic')->limit(8)->get();
        $first = Carbon::now(self::ZONE)->startOfDay()->subDays(13);
        $days = HelpRequest::query()->toBase()->where('created_at', '>=', $first)->selectRaw('(created_at at time zone ?)::date as day, count(*) as n', [self::ZONE])->groupBy('day')->pluck('n', 'day');
        $dates = array_map(fn (int $i): Carbon => $first->copy()->addDays($i), range(0, 13));

        return [
            'all' => $all,
            'requests' => array_values(HelpRequest::query()->when(! $all, fn ($q) => $q->where('stage', 'open')->orderByDesc('urgent')->orderBy('waiting_since'))->when($all, fn ($q) => $q->latest('updated_at'))->orderBy('id')->limit(100)->get()->map(fn (HelpRequest $r): array => [...$this->line($r), 'name' => $r->name, 'from' => $this->from($r)])->all()),
            'numbers' => ['open' => (clone $open)->count(), 'urgent' => (clone $open)->where('urgent', true)->count(), 'oldest' => $oldest === null ? null : (int) Carbon::parse($oldest)->diffInMinutes(now()), 'speed' => $speed === null ? null : (int) round((float) $speed / 60), 'looks' => SupportLook::query()->where('state', 'open')->where('ends_at', '>', now())->count()],
            'topics' => array_values($topics->map(fn (object $t): array => ['name' => $this->topics[$t->kind][$t->topic] ?? $t->topic, 'value' => (int) $t->n])->all()),
            'days' => ['labels' => array_map(fn (Carbon $d): string => $d->format('j M'), $dates), 'values' => array_map(fn (Carbon $d): int => (int) ($days[$d->toDateString()] ?? 0), $dates)],
        ];
    }

    /** @return array<string, mixed> */
    public function forHq(HelpRequest $r, string $me): array
    {
        return [
            ...$this->thread($r), 'name' => $r->name, 'phone' => $r->phone, 'from' => $this->from($r), 'centreId' => $r->for_centre_id,
            'looks' => array_values(SupportLook::query()->where('request_id', $r->id)->latest()->orderByDesc('id')->get()->map(fn (SupportLook $l): array => [...$this->look($l), 'mine' => $l->hq_member_id === $me])->all()),
        ];
    }

    /** @return array{id: string, who: string, areas: array<string, string>, why: string, hours: int, state: string, by: ?string, until: ?string} */
    public function look(SupportLook $l): array
    {
        return ['id' => $l->id, 'who' => $l->hq_name, 'areas' => array_intersect_key(SupportLook::AREAS, array_flip($l->areas)), 'why' => $l->why, 'hours' => $l->hours, 'state' => $l->state === 'open' && ! $l->isOpen() ? 'ended' : $l->state, 'by' => $l->answered_by, 'until' => $l->ends_at === null ? null : $this->at($l->ends_at)];
    }

    /** @return array{id: string, number: int, kind: string, topic: string, stage: string, urgent: bool, unread: bool, at: string, waiting: ?int} */
    private function line(HelpRequest $r): array
    {
        return ['id' => $r->id, 'number' => $r->number, 'kind' => $r->kind, 'topic' => $this->topics[$r->kind][$r->topic] ?? $r->topic, 'stage' => $r->stage, 'urgent' => $r->urgent, 'unread' => $r->unread, 'at' => $this->at($r->created_at), 'waiting' => $r->waiting_since === null ? null : (int) $r->waiting_since->diffInMinutes(now())];
    }

    private function from(HelpRequest $r): string
    {
        return match ($r->kind) {
            'centre' => Centre::query()->find($r->for_centre_id)->name ?? '', 'vendor' => Vendor::query()->find($r->vendor_id)->name ?? '', default => 'Patient'
        };
    }

    private function at(Carbon $at): string
    {
        return $at->copy()->setTimezone(self::ZONE)->format('j M, H:i');
    }
}
