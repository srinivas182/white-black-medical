<?php

declare(strict_types=1);

namespace App\TheatreStock;

use App\FirstHour\Arrival;
use App\Shelf\ShelfItem;
use App\Theatre\TheatreCase;
use App\Wards\Stay;
use App\WardStock\ChargeDesk;
use Illuminate\Support\Collection;

/** What an operation adds to the costs of a stay, in the prices that the hospital has agreed on. Only offered: a person counts, and nothing is billed by itself. */
final readonly class TheatreCharges
{
    /** @return ?int Minutes that count. Null: not charged, or a time is missing */
    public function minutes(string $caseId): ?int
    {
        $rule = TheatreTimeRule::now();

        if ($rule === null || $rule->stay_item_id === null) {
            return null;
        }

        $times = TheatreStockDesk::times($caseId);
        $a = $times[(string) $rule->since] ?? null;
        $b = $times[(string) $rule->till] ?? null;

        if ($a === null || $b === null) {
            return null;
        }

        $step = max(1, (int) $rule->step);

        return max((int) $rule->least, (int) (ceil((int) ceil($a->diffInSeconds($b) / 60) / $step) * $step));
    }

    /**
     * For the count of the costs, by item of the price list. What was opened and not used is not charged to a patient.
     *
     * @return array<string, int>
     */
    public function used(string $stayId): array
    {
        $links = ChargeDesk::links();
        $out = [];

        foreach ($this->cases($stayId) as $case) {
            foreach ($this->counted($case->id) as $u) {
                $price = $links->get($u->item_id)?->stay_item_id;
                $price === null || $out[$price] = ($out[$price] ?? 0) + $u->amount;
            }

            $minutes = $this->minutes($case->id);
            $item = TheatreTimeRule::now()?->stay_item_id;
            $minutes === null || $item === null || $out[$item] = ($out[$item] ?? 0) + $minutes;
        }

        return $out;
    }

    /**
     * What an operation used, and nobody has said what it costs. Also a time that is missing.
     *
     * @return list<array{key: string, name: string, count: int, unit: string}>
     */
    public function holes(string $stayId): array
    {
        $links = ChargeDesk::links();
        $out = [];

        foreach ($this->cases($stayId) as $case) {
            $uses = $this->counted($case->id)->reject(fn (TheatreUse $u): bool => $links->has($u->item_id))->groupBy('item_id');
            $items = ShelfItem::query()->whereIn('id', $uses->keys())->get()->keyBy('id');

            foreach ($uses as $id => $of) {
                $item = $items->firstOrFail('id', $id);
                $out[] = ['key' => "theatre:{$case->id}:{$id}", 'name' => "{$item->title()}, in the theatre", 'count' => (int) $of->sum('amount'), 'unit' => $item->unit];
            }

            TheatreTimeRule::now()?->stay_item_id !== null && $this->minutes($case->id) === null && $out[] = ['key' => "time:{$case->id}", 'name' => "Time in the theatre on {$case->day}. A time is missing", 'count' => 1, 'unit' => 'operation'];
        }

        return $out;
    }

    /**
     * One operation, line by line, with the prices of one list.
     *
     * @param  Collection<array-key, int>  $prices  Cents by item of the price list
     * @return list<array{name: string, count: int, unit: string, cents: ?int, free: bool}>
     */
    public function lines(string $caseId, Collection $prices): array
    {
        $links = ChargeDesk::links();
        $uses = $this->counted($caseId);
        $items = ShelfItem::query()->whereIn('id', $uses->pluck('item_id')->unique())->get()->keyBy('id');
        $lines = array_values($uses->groupBy('item_id')->map(function (Collection $same, string $id) use ($links, $prices, $items): array {
            $link = $links->get($id);
            $free = $link !== null && $link->stay_item_id === null;
            $each = $link?->stay_item_id === null ? null : $prices->get($link->stay_item_id);
            $count = (int) $same->sum('amount');
            $item = $items->firstOrFail('id', $id);

            return ['name' => $item->title(), 'count' => $count, 'unit' => $item->unit, 'cents' => $free ? 0 : ($each === null ? null : $count * $each), 'free' => $free];
        })->all());
        $minutes = $this->minutes($caseId);
        $rule = TheatreTimeRule::now();

        if ($minutes !== null && $rule?->stay_item_id !== null) {
            $each = $prices->get($rule->stay_item_id);
            $lines[] = ['name' => 'Time in the theatre', 'count' => $minutes, 'unit' => 'minutes', 'cents' => $each === null ? null : $minutes * $each, 'free' => false];
        }

        return $lines;
    }

    /** The stay in which an operation happened. Null: none, or nobody knows yet who it is. */
    public function stay(TheatreCase $case): ?Stay
    {
        $file = $case->file()?->id;

        return $file === null ? null : Stay::query()->where('patient_id', $file)->whereNotNull('in_at')->where('in_at', '<', "{$case->day} 23:59:59")->where(fn ($q) => $q->whereNull('ended_at')->orWhere('ended_at', '>=', "{$case->day} 00:00:00"))->orderByDesc('in_at')->first();
    }

    /** @return list<TheatreCase> */
    private function cases(string $stayId): array
    {
        $patient = Stay::query()->findOrFail($stayId)->patient_id;

        return array_values(TheatreCase::query()->with(['patient', 'arrival'])->whereNull('off_at')->where(fn ($q) => $q->where('patient_id', $patient)->orWhereIn('arrival_id', Arrival::query()->where('patient_id', $patient)->select('id')))->get()->filter(fn (TheatreCase $c): bool => $this->stay($c)?->id === $stayId)->all());
    }

    /** @return Collection<int, TheatreUse> */
    private function counted(string $caseId): Collection
    {
        return TheatreUse::query()->where('case_id', $caseId)->whereNull('undone_at')->where('way', '<>', 'opened')->orderBy('created_at')->orderBy('id')->get()->toBase();
    }
}
