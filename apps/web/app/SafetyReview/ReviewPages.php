<?php

declare(strict_types=1);

namespace App\SafetyReview;

use App\Country\Country;
use App\Identity\HqMember;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Reviews and points in the shape that screens need. */
final readonly class ReviewPages
{
    public function __construct(private ReviewRules $rules, private ReviewDesk $desk, private ThreatBook $threats) {}

    /** The number in the menu: serious points that nobody has repaired. */
    public function waiting(): int
    {
        $today = $this->today();

        return ReviewPoint::query()->with('lines')->get()->filter(fn (ReviewPoint $p): bool => in_array($p->state($today), ['open', 'fixed'], true) && $p->weight === 'serious')->count();
    }

    /** @return array<string, mixed> */
    public function page(HqMember $me): array
    {
        $today = $this->today();
        $points = $this->points();
        $threats = $this->threats->all();
        $from = Carbon::parse($today)->startOfWeek()->subWeeks($this->rules->number('weeks') - 1);
        $weeks = array_map(fn (int $i): string => $from->copy()->addWeeks($i)->toDateString(), range(0, $this->rules->number('weeks') - 1));
        $week = fn (Carbon $at): string => $at->copy()->setTimezone(Country::zone())->startOfWeek()->toDateString();
        $found = $points->countBy(fn (ReviewPoint $p): string => $week($p->created_at));
        $closed = $points->flatMap(fn (ReviewPoint $p): Collection => $p->state($today) === 'closed' ? collect([$p->lines->last()]) : collect())->filter()->countBy(fn (ReviewLine $l): string => $week($l->created_at));

        return [
            'points' => array_values($points->map(fn (ReviewPoint $p): array => $this->point($p, $today, $me))->all()),
            'reviews' => array_values(SafetyReview::query()->orderByDesc('number')->limit(20)->get()->map(fn (SafetyReview $r): array => ['id' => $r->id, 'number' => $r->number, 'kind' => $r->kind, 'name' => $r->name, 'company' => $r->company, 'work' => $r->work, 'scope' => $r->scope, 'until' => $r->until, 'live' => $r->stopped_at === null && $r->until >= $today, 'free' => $r->free_at === null ? null : $this->time($r->free_at), 'finished' => $r->finished_at === null ? null : $this->time($r->finished_at), 'verdict' => $r->verdict, 'by' => $r->made_name, 'found' => $points->where('review_id', $r->id)->count()])->all()),
            'reviewed' => $this->desk->isReviewed(), 'dangers' => $this->sums($threats),
            'weeks' => ['labels' => array_map(fn (string $w): string => Carbon::parse($w)->format('j M'), $weeks), 'found' => array_map(fn (string $w): int => (int) ($found[$w] ?? 0), $weeks), 'closed' => array_map(fn (string $w): int => (int) ($closed[$w] ?? 0), $weeks)],
        ];
    }

    /** @return array<string, mixed> What the person from outside sees. No name of a centre, and nothing about a patient */
    public function outside(SafetyReview $r): array
    {
        $today = $this->today();
        $base = ['name' => $r->name, 'company' => $r->company, 'kind' => $r->kind, 'scope' => $r->scope, 'until' => $r->until, 'free' => $r->free_at !== null, 'finished' => $r->finished_at === null ? null : $this->time($r->finished_at), 'verdict' => $r->verdict];

        // First this person says: I do not work for you. Before that there is nothing to read.
        return $r->free_at === null ? [...$base, 'points' => [], 'threats' => [], 'dangers' => null] : [...$base, 'points' => array_values($this->points()->where('kind', $r->kind)->map(fn (ReviewPoint $p): array => $this->point($p, $today, $r))->all()), 'threats' => $this->threats->all(), 'dangers' => $this->sums($this->threats->all())];
    }

    /** @return Collection<int, ReviewPoint> The worst first */
    private function points(): Collection
    {
        $order = array_flip(array_keys($this->rules->weights));

        return ReviewPoint::query()->with('lines')->orderByDesc('number')->limit($this->rules->number('most'))->get()->toBase()->sortBy(fn (ReviewPoint $p): int => $order[$p->weight])->values();
    }

    /** @return array<string, mixed> */
    private function point(ReviewPoint $p, string $today, SafetyReview|HqMember $me): array
    {
        $state = $p->state($today);
        $last = $p->lines->last();
        $threat = $p->threat === null ? null : $this->threats->one($p->threat);

        return [
            'id' => $p->id, 'number' => $p->number, 'kind' => $p->kind, 'area' => $p->area, 'weight' => $p->weight, 'title' => $p->title, 'words' => $p->words, 'state' => $state, 'outside' => $p->review_id !== null, 'by' => $p->made_name, 'at' => $this->time($p->created_at), 'until' => $state === 'kept' ? $last?->until : null,
            'threat' => $threat === null ? null : ['number' => $threat['number'], 'danger' => $threat['danger']],
            'lines' => array_values($p->lines->map(fn (ReviewLine $l): array => ['id' => $l->id, 'kind' => $l->kind, 'words' => $l->words, 'proof' => $l->proof, 'until' => $l->until, 'by' => $l->made_name, 'outside' => $l->review_id !== null, 'at' => $this->time($l->created_at)])->all()),
            'mayJudge' => $state === 'fixed' && ($me instanceof SafetyReview ? $p->kind === $me->kind : $p->review_id === null && $last?->made_by !== $me->id),
        ];
    }

    /**
     * @param  list<array{number: int, danger: string, answer: string, state: string, open: bool, tested: bool}>  $threats
     * @return array{all: int, tested: int, open: int}
     */
    private function sums(array $threats): array
    {
        return ['all' => count($threats), 'tested' => count(array_filter($threats, fn (array $t): bool => $t['tested'])), 'open' => count(array_filter($threats, fn (array $t): bool => $t['open']))];
    }

    private function today(): string
    {
        return Country::here()->today()->toDateString();
    }

    private function time(Carbon $at): string
    {
        return $at->copy()->setTimezone(Country::zone())->format('Y-m-d H:i');
    }
}
