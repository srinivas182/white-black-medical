<?php

declare(strict_types=1);

namespace App\Ways;

use App\Care\VitalSigns;
use App\Diary\Visit;
use App\Diary\VisitState;
use App\Notes\Note;
use App\Queue\Place;
use App\Queue\Urgency;
use App\VisitPackages\PackageUse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Where visits stand on their way. Worked out from the lines each time, so it never disagrees with them.
 *
 * @phpstan-import-type Step from WayVersion
 *
 * @phpstan-type Stand array{step: Step, state: 'open'|'done'|'skipped', mark: ?WayMark}
 */
final readonly class WayStates
{
    public function __construct(private WayRules $rules) {}

    /** @return list<Stand> */
    public function one(VisitWay $way): array
    {
        return $this->many(collect([$way]))[$way->visit_id];
    }

    /**
     * @param  Collection<int, VisitWay>  $ways  With version and visit
     * @return array<string, list<Stand>> By visit
     */
    public function many(Collection $ways): array
    {
        $ids = $ways->pluck('visit_id')->all();
        $marks = WayMark::query()->with(['person', 'proof'])->whereIn('visit_id', $ids)->orderBy('created_at')->orderBy('id')->get()->groupBy('visit_id');
        $proofs = [
            'vitals' => VitalSigns::query()->whereIn('visit_id', $ids)->pluck('visit_id')->flip(),
            'note' => Note::query()->whereIn('visit_id', $ids)->pluck('visit_id')->flip(),
            'bill' => PackageUse::query()->whereIn('visit_id', $ids)->whereNull('undone_at')->pluck('visit_id')->merge($ways->filter(fn (VisitWay $w): bool => $w->visit->bill_id !== null)->pluck('visit_id'))->flip(),
        ];
        $found = [];

        foreach ($ways as $way) {
            $last = ($marks->get($way->visit_id) ?? collect())->keyBy('step');
            $found[$way->visit_id] = array_map(function (array $step) use ($last, $proofs, $way): array {
                /** @var ?WayMark $mark */
                $mark = $last->get($step['id']);
                $proof = $step['key'] === null ? null : ($this->rules->ready[$step['key']]['proof'] ?? null);
                $proven = $proof !== null && isset($proofs[$proof][$way->visit_id]);
                $state = $proven ? 'done' : match ($mark?->kind) {
                    'done' => 'done', 'skipped' => 'skipped', default => 'open',
                };

                return ['step' => $step, 'state' => $state, 'mark' => $proven || $state === 'open' ? null : $mark];
            }, $way->version->steps);
        }

        return $found;
    }

    /**
     * The first one that is open and has to be done, up to this part.
     *
     * @param  list<Stand>  $stands
     * @param  list<string>  $parts
     * @return ?Step
     */
    public static function missing(array $stands, array $parts): ?array
    {
        return array_find($stands, fn (array $s): bool => $s['state'] === 'open' && $s['step']['must'] && in_array($s['step']['part'], $parts, true))['step'] ?? null;
    }

    /**
     * Whose turn it is.
     *
     * @param  list<Stand>  $stands
     * @return ?Step
     */
    public static function next(array $stands): ?array
    {
        return self::missing($stands, ['before', 'with', 'after']) ?? array_find($stands, fn (array $s): bool => $s['state'] === 'open')['step'] ?? null;
    }

    /** Since when the visit stands where it stands. */
    public static function since(Visit $visit): Carbon
    {
        $mark = WayMark::query()->where('visit_id', $visit->id)->max('created_at');
        $times = array_filter([$visit->arrived_at, $visit->inside_at, $visit->done_at, $mark === null ? null : Carbon::parse((string) $mark)]);

        return collect($times)->sortByDesc(fn (Carbon $t): int => $t->getTimestamp())->first() ?? now();
    }

    /** Nothing may hold up somebody who cannot wait. */
    public static function isUrgent(Visit $visit): bool
    {
        return in_array($visit->state, [VisitState::Arrived, VisitState::Inside, VisitState::Done], true) && Place::query()->where('visit_id', $visit->id)->where('urgency', '<>', Urgency::Normal->value)->exists();
    }
}
