<?php

declare(strict_types=1);

namespace App\Fixes;

use App\Centres\Centre;
use App\Country\Country;
use App\FirstWeeks\TrainingRules;
use App\Support\HelpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** The list of fixes in the shape that screens need. */
final readonly class FixReport
{
    private const string ZONE = 'Africa/Johannesburg';

    private const int DAYS = 14;

    public function __construct(private TrainingRules $rules) {}

    /** @return array<string, mixed> */
    public function page(): array
    {
        // What stops the work first, then what most people asked for.
        $open = $this->lines(Fix::query()->whereIn('state', Fix::OPEN)->orderByRaw("array_position(array['stops', 'slows', 'small'], harm::text), created_at, id")->limit(200)->get()->all());
        $late = count(array_filter($open, fn (array $f): bool => $f['late'] !== null));
        $n = Fix::query()->toBase()->selectRaw("count(*) filter (where state in ('new', 'doing'))::int as open, count(*) filter (where state in ('new', 'doing') and harm = 'stops')::int as stops, count(*) filter (where state = 'done' and ended_at > ?)::int as done, percentile_cont(0.5) within group (order by extract(epoch from ended_at - created_at) / 3600) filter (where state = 'done' and ended_at > ?) as middle", [now()->subDays(7), now()->subDays(30)])->first();

        return [
            'fixes' => $open, 'ended' => $this->lines(Fix::query()->whereNotIn('state', Fix::OPEN)->orderByDesc('ended_at')->orderBy('id')->limit(20)->get()->all()),
            'numbers' => ['open' => (int) ($n->open ?? 0), 'stops' => (int) ($n->stops ?? 0), 'late' => $late, 'done' => (int) ($n->done ?? 0), 'middle' => isset($n->middle) ? (int) round((float) $n->middle) : null],
            'days' => $this->days(),
        ];
    }

    /** Over the time that we gave ourselves. */
    public function waiting(): int
    {
        $late = Fix::query()->whereIn('state', Fix::OPEN)->where(function ($q): void {
            foreach ($this->rules->harms as $harm => $about) {
                $about['hours'] !== null && $q->orWhere(fn ($w) => $w->where('harm', $harm)->where('created_at', '<', now()->subHours($about['hours'])));
            }
        });

        return $late->count();
    }

    /** @return array{fix: ?array<string, mixed>, fixes: list<array{id: string, title: string}>} For the page of one question */
    public function forRequest(HelpRequest $request): array
    {
        $fix = $request->fix_id === null ? null : Fix::query()->find($request->fix_id);

        return ['fix' => $fix === null ? null : $this->lines([$fix])[0], 'fixes' => array_values(Fix::query()->whereIn('state', Fix::OPEN)->orderBy('title')->limit(200)->get()->map(fn (Fix $f): array => ['id' => $f->id, 'title' => $f->title])->all())];
    }

    /** @return list<array{id: string, title: string, words: string, day: string, yours: bool}> What came out of it. What this centre told us stands first */
    public function forCentre(Centre $centre): array
    {
        $yours = HelpRequest::query()->where('for_centre_id', $centre->id)->whereNotNull('fix_id')->distinct()->pluck('fix_id')->flip();

        return array_values(Fix::query()->where('state', 'done')->where('ended_at', '>', now()->subDays($this->rules->shownDays))->orderByDesc('ended_at')->limit(50)->get()
            ->map(fn (Fix $f): array => ['id' => $f->id, 'title' => $f->title, 'words' => (string) $f->words, 'day' => $f->ended_at?->copy()->setTimezone(Country::of($centre->country)->timezone)->toDateString() ?? '', 'yours' => $yours->has($f->id)])
            ->sortByDesc('yours')->take(6)->all());
    }

    /**
     * @param  array<int, Fix>  $fixes
     * @return list<array<string, mixed>>
     */
    private function lines(array $fixes): array
    {
        $asked = HelpRequest::query()->toBase()->whereIn('fix_id', array_map(fn (Fix $f): string => $f->id, $fixes))->groupBy('fix_id')->selectRaw('fix_id, count(distinct account_id)::int as people, count(distinct for_centre_id)::int as centres')->get()->keyBy('fix_id');

        return array_values(array_map(function (Fix $f) use ($asked): array {
            $hours = $this->rules->harms[$f->harm]['hours'];
            $age = (int) $f->created_at->diffInHours($f->ended_at ?? now());

            return [
                'id' => $f->id, 'number' => $f->number, 'title' => $f->title, 'kind' => $f->kind, 'harm' => $f->harm, 'state' => $f->state, 'words' => $f->words, 'at' => $f->created_at->copy()->setTimezone(self::ZONE)->format('j M, H:i'), 'by' => $f->by,
                'asked' => (int) ($asked->get($f->id)->people ?? 0), 'centres' => (int) ($asked->get($f->id)->centres ?? 0), 'hours' => $age, 'late' => $f->isOpen() && $hours !== null && $age >= $hours ? $age - $hours : null, 'ended' => $f->ended_at?->copy()->setTimezone(self::ZONE)->format('j M, H:i'),
            ];
        }, $fixes));
    }

    /** @return array{labels: list<string>, fresh: list<int>, done: list<int>} */
    private function days(): array
    {
        $first = Carbon::now(self::ZONE)->startOfDay()->subDays(self::DAYS - 1);
        $days = array_map(fn (int $i): Carbon => $first->copy()->addDays($i), range(0, self::DAYS - 1));
        $from = $first->copy()->utc();
        $fresh = DB::table('fixes')->where('created_at', '>=', $from)->selectRaw("to_char(created_at at time zone ?, 'YYYY-MM-DD') as day, count(*)::int as n", [self::ZONE])->groupByRaw('1')->pluck('n', 'day')->all();
        $done = DB::table('fixes')->where('state', 'done')->where('ended_at', '>=', $from)->selectRaw("to_char(ended_at at time zone ?, 'YYYY-MM-DD') as day, count(*)::int as n", [self::ZONE])->groupByRaw('1')->pluck('n', 'day')->all();
        $of = fn (array $n): array => array_map(fn (Carbon $d): int => (int) ($n[$d->toDateString()] ?? 0), $days);

        return ['labels' => array_map(fn (Carbon $d): string => $d->format('j M'), $days), 'fresh' => $of($fresh), 'done' => $of($done)];
    }
}
