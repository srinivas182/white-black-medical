<?php

declare(strict_types=1);

namespace App\Wards;

use App\Centres\Centre;
use App\Country\Country;
use Illuminate\Database\Eloquent\Collection;

/** When people may visit one ward: its own times, or the ones for all wards. */
final readonly class VisitBook
{
    private const int AHEAD = 14;

    /** @return ?array{hours: list<array{days: list<int>, from: string, until: string}>, people: ?int, words: string, breaks: list<array{from: string, until: string, words: string}>} Null: nobody has written any */
    public function of(?string $ward, Centre $centre): ?array
    {
        $own = $ward === null ? null : VisitTimes::query()->where('ward_id', $ward)->orderByDesc('id')->first();
        // An empty line means: this ward goes with all the others again.
        $times = $own !== null && ($own->hours !== [] || $own->words !== '') ? $own : VisitTimes::query()->whereNull('ward_id')->orderByDesc('id')->first();
        $breaks = array_values($this->breaks($centre)->filter(fn (VisitBreak $b): bool => $b->ward_id === null || $b->ward_id === $ward)->map(fn (VisitBreak $b): array => ['from' => $b->from_day, 'until' => $b->until_day, 'words' => $b->words])->all());

        return ($times === null || ($times->hours === [] && $times->words === '')) && $breaks === [] ? null : ['hours' => $times->hours ?? [], 'people' => $times?->people, 'words' => $times->words ?? '', 'breaks' => $breaks];
    }

    /** @return Collection<int, VisitBreak> Now and in the next two weeks */
    public function breaks(Centre $centre): Collection
    {
        $today = Country::of($centre->country)->today();

        return VisitBreak::query()->whereNull('off_at')->where('until_day', '>=', $today->toDateString())->where('from_day', '<=', $today->copy()->addDays(self::AHEAD)->toDateString())->orderBy('from_day')->orderBy('id')->get();
    }
}
