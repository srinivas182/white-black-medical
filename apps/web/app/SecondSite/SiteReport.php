<?php

declare(strict_types=1);

namespace App\SecondSite;

use App\Access\HqAbility;
use App\Activity\ActivityLog;
use App\Country\Country;
use App\Identity\HqMember;
use App\Refusal;
use App\Watch\Alarm;
use App\Watch\DutyWeek;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** The page Second site: could it take over, when was it practised, and what has to be done. */
final readonly class SiteReport
{
    public function __construct(private SiteTalk $talk, private ActivityLog $log) {}

    /** @return array<string, mixed> */
    public function page(HqMember $me): array
    {
        [$first, $second] = DutyWeek::people();
        $real = DB::table('site_practices')->where(['ok' => true, 'real' => true])->max('day');
        $reached = Alarm::query()->where('kind', 'test')->whereNotNull('taken_at')->max('taken_at');
        $today = Country::here()->today();

        return [
            'pair' => $this->pair(), 'duty' => ['first' => $first?->name, 'second' => $second?->name], 'may' => $me->may(HqAbility::KeepRunning),
            'realAgo' => $real === null ? null : (int) Carbon::parse((string) $real)->diffInDays($today->toDateString()),
            'reachedAgo' => $reached === null ? null : (int) Carbon::parse((string) $reached)->diffInDays(now()),
            'practices' => array_values(DB::table('site_practices')->orderByDesc('day')->orderByDesc('id')->limit(12)->get()->map(fn (object $p): array => ['day' => (string) $p->day, 'seconds' => (int) $p->seconds, 'lost' => $p->lost === null ? null : (int) $p->lost, 'ok' => (bool) $p->ok, 'real' => (bool) $p->real, 'words' => (string) $p->words, 'by' => (string) $p->by])->all()),
            'terms' => array_values(DB::table('site_terms')->orderByDesc('term')->limit(10)->get()->map(fn (object $t): array => ['term' => (int) $t->term, 'site' => (string) $t->site, 'kind' => (string) $t->kind, 'by' => (string) $t->by, 'why' => (string) $t->why, 'at' => $this->time(Carbon::parse((string) $t->created_at))])->all()),
        ];
    }

    /**
     * For the alarm each minute.
     *
     * @return array{bool, string}
     */
    public function ready(): array
    {
        $pair = SiteTalk::paired() ? $this->pair() : null;

        return match (true) {
            $pair === null => [true, 'There is none'],
            $pair['heard'] === null => [false, 'It has not answered yet'],
            $pair['silent'] >= 5 => [false, "Silent for {$pair['silent']} min"],
            $pair['looks'] === [] => [false, 'It does not follow this site'],
            ($bad = array_filter($pair['looks'], fn (array $l): bool => ! $l['ok'])) !== [] => [false, count($bad).(count($bad) === 1 ? ' thing is' : ' things are').' not fine'],
            default => [true, 'It could take over'],
        };
    }

    /** @param  array{day: string, minutes: float, lost: ?int, ok: bool, real: bool, words: string, key: string}  $data */
    public function practised(array $data, HqMember $by): void
    {
        $day = Carbon::parse($data['day']);
        $day->lte(Country::here()->today()->toDateString()) || throw new Refusal('This day has not come yet.');
        DB::transaction(function () use ($data, $day, $by): void {
            $new = DB::table('site_practices')->insertOrIgnore(['day' => $day->toDateString(), 'seconds' => (int) round(60 * $data['minutes']), 'lost' => $data['lost'], 'ok' => $data['ok'], 'real' => $data['real'], 'words' => $data['words'], 'by' => $by->name, 'key' => $data['key'], 'created_at' => now()]);
            $new === 1 && $this->log->hq($by, 'site.practised', ['day' => $day->format('j M Y'), 'item' => $data['ok'] ? 'It worked' : 'It did not work']);
        });
    }

    /** @return ?array{here: string, there: string, heard: ?string, silent: ?int, behind: ?int, looks: list<array{key: string, ok: bool, hard: bool, words: string}>} */
    private function pair(): ?array
    {
        // Only for looking at the page. It opens and stops nothing.
        $demo = config()->boolean('platform.demo') && ! app()->isProduction() ? Cache::get('site:demo') : null;

        if (! SiteTalk::paired() && $demo === null) {
            return null;
        }

        /** @var ?array{site: string, heard: int, behind: ?int, looks: list<array{key: string, ok: bool, hard: bool, words: string}>} $said */
        $said = SiteTalk::paired() ? $this->talk->heard() : $demo;

        return ['here' => config()->string('platform.site'), 'there' => $said['site'] ?? '', 'heard' => $said === null ? null : $this->time(Carbon::createFromTimestamp($said['heard'])),
            'silent' => $said === null ? null : max(0, intdiv(now()->getTimestamp() - $said['heard'], 60)), 'behind' => $said['behind'] ?? null, 'looks' => $said['looks'] ?? []];
    }

    private function time(Carbon $at): string
    {
        return $at->copy()->setTimezone(Country::zone())->format('j M Y, H:i');
    }
}
