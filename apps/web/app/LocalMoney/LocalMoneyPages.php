<?php

declare(strict_types=1);

namespace App\LocalMoney;

use App\Access\Ability;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Prices\Service;
use App\Prices\VatSettings;

/** What the page Money of your country shows a centre. */
final readonly class LocalMoneyPages
{
    public function __construct(private LocalMoney $rules, private WayDesk $desk) {}

    /** @return array<string, mixed> */
    public function centre(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $today = $country->today();
        $rate = $country->vatRateOn($today->toDateString());
        $first = $today->copy()->subDays($this->rules->number('chartDays') - 1);
        $sums = $this->desk->sums($first->toDateString(), $today->toDateString());
        $numbers = $this->desk->numbers();
        // Also a way that HQ has taken off, as long as its days are still to compare.
        $ways = CountryWay::query()->where('country', $centre->country)->whereNotNull('checked_at')->where(fn ($q) => $q->whereNull('off_at')->orWhereIn('id', array_keys($sums)))->orderBy('title')->orderBy('id')->get();
        $names = StaffMember::query()->get()->mapWithKeys(fn (StaffMember $m): array => [$m->id => $m->name]);
        $from = $today->copy()->subDays($this->rules->number('compareDays'))->toDateString();
        $looks = WayDay::query()->where('day', '>=', $from)->orderBy('id')->get()->keyBy(fn (WayDay $d): string => "{$d->way_id} {$d->day}");
        $agrees = $me->may(Ability::AgreeToMoneyChange);

        return [
            'country' => $country->title, 'today' => $today->toDateString(), 'maySet' => $me->may(Ability::SetBills), 'mayWrite' => $me->may(Ability::MakeBills), 'mayAgree' => $agrees, 'mayPrices' => $me->may(Ability::ManagePrices), 'registered' => VatSettings::current()->registered, 'rate' => $rate,
            'next' => self::next($country), 'standard' => Service::query()->where(['offered' => true, 'vat_kind' => 'standard'])->count(),
            'ways' => array_values($ways->map(function (CountryWay $w) use ($numbers, $sums, $names, $looks, $from, $today, $me, $agrees): array {
                $now = $w->off_at === null ? $numbers->get($w->id) : null;
                $coming = $w->off_at === null ? $this->desk->coming($w->id) : null;
                $days = [];

                foreach ($sums[$w->id] ?? [] as $day => $s) {
                    // Today is not over yet.
                    if ($day >= $from && $day < $today->toDateString()) {
                        $look = $looks->get("{$w->id} {$day}");
                        $days[$day] = ['day' => $day, 'here' => $s['cents'], 'count' => $s['count'], 'there' => $look?->there_cents, 'by' => $look === null ? null : $names[$look->made_by] ?? 'Former colleague', 'words' => $look?->words];
                    }
                }

                krsort($days);
                $at = fn (CentreWay $c): ?string => $c->starts_at?->copy()->setTimezone($today->getTimezone())->format('D j M, H:i');

                return [
                    'id' => $w->id, 'title' => $w->title, 'numberName' => $w->number_name, 'numberHint' => $w->number_hint, 'codeName' => $w->code_name,
                    'now' => $now === null ? null : ['id' => $now->id, ...$now->body, 'since' => $at($now)],
                    'coming' => $coming === null ? null : ['id' => $coming->id, ...$coming->body, 'state' => $coming->state, 'asker' => $names[$coming->asked_by] ?? '', 'starts' => $at($coming), 'mayAgree' => $agrees && $coming->state === 'waiting' && $coming->asked_by !== $me->id],
                    'days' => array_values($days),
                ];
            })->all()),
            'chart' => [
                'labels' => array_map(fn (int $i): string => $first->copy()->addDays($i)->format('j M'), range(0, $this->rules->number('chartDays') - 1)),
                'series' => array_values($ways->filter(fn (CountryWay $w): bool => isset($sums[$w->id]))->map(fn (CountryWay $w): array => ['name' => $w->title, 'values' => array_map(fn (int $i): int => $sums[$w->id][$first->copy()->addDays($i)->toDateString()]['cents'] ?? 0, range(0, $this->rules->number('chartDays') - 1))])->all()),
            ],
        ];
    }

    /** @return ?array{rate: int, from: string} The next change of the tax */
    public static function next(Country $country): ?array
    {
        $next = array_find($country->rates(), fn (array $r): bool => $r['from'] > $country->today()->toDateString());

        return $next === null ? null : ['rate' => $next['basisPoints'], 'from' => $next['from']];
    }
}
