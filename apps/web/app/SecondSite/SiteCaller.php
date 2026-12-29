<?php

declare(strict_types=1);

namespace App\SecondSite;

use App\Access\HqAbility;
use App\Identity\Account;
use App\Identity\HqMember;
use App\Messages\Messenger;
use App\Watch\DutyWeek;
use Illuminate\Support\Facades\Cache;

/** The first site cannot say that it is dead. So the second one calls the person on call, out of its own copy, without writing anything. */
final readonly class SiteCaller
{
    private const string MIND = 'site:calls';

    public function __construct(private SiteTalk $talk, private SiteRules $rules, private Messenger $messenger) {}

    /** @return list<string> Who was called now */
    public function run(bool $works): array
    {
        /** @var ?array{since: int, step: int, at: int, who: list<string>} $mind */
        $mind = Cache::get(self::MIND);

        if ($works) {
            Cache::forget(self::MIND);

            return $mind === null || $mind['who'] === [] ? [] : $this->tell($mind['who'], 'the first site works again.');
        }

        $now = now()->getTimestamp();
        $mind ??= ['since' => $this->talk->heard()['heard'] ?? $now, 'step' => 0, 'at' => 0, 'who' => []];
        $steps = $this->rules->calls;
        $due = $mind['step'] < count($steps) ? $now >= $mind['since'] + 60 * ($this->rules->callAfterMinutes + $steps[$mind['step']]) : $now >= $mind['at'] + 60 * $this->rules->callAgainMinutes;
        $names = [];

        if ($due) {
            [$first, $second] = DutyWeek::people();
            $one = match ($mind['step']) {
                0 => $first, 1 => $second, default => null
            };
            $people = $one !== null ? [$one] : HqMember::query()->get()->filter(fn (HqMember $m): bool => $m->may(HqAbility::HandleUpdates))->take(20)->all();
            $ids = array_values(array_map(fn (HqMember $m): string => $m->id, $people));
            $names = $this->tell($ids, 'the first site does not work. The second site waits, and two people can switch to it.');
            // Nobody could be reached: the next minute calls the next one, and does not wait.
            $mind = [...$mind, 'step' => $mind['step'] + 1, 'at' => $now, 'who' => array_values(array_unique([...$mind['who'], ...$ids]))];
            $names === [] && $mind['since'] = min($mind['since'], $now - 60 * ($this->rules->callAfterMinutes + ($steps[$mind['step']] ?? 0)));
        }

        Cache::put(self::MIND, $mind, 86400);

        return $names;
    }

    /**
     * @param  list<string>  $ids
     * @return list<string>
     */
    private function tell(array $ids, string $news): array
    {
        return array_values(array_filter(array_map(function (HqMember $member) use ($news): ?string {
            $phone = Account::query()->find($member->account_id)?->phone;

            return $phone !== null && $this->messenger->withoutBook('alarm_news', ['news' => $news, 'link' => config()->string('platform.own_site') ?: config()->string('app.url')], (string) $phone) ? $member->name : null;
        }, HqMember::query()->whereKey($ids)->get()->all())));
    }
}
