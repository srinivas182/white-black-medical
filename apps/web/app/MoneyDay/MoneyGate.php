<?php

declare(strict_types=1);

namespace App\MoneyDay;

use App\Centres\Centre;
use App\StayFinal\StayFinal;
use App\Updates\Updates;

/** Stands in front of the first real bills of stays. It is asked by the desk that closes a bill. */
final readonly class MoneyGate
{
    public function __construct(private Updates $updates) {}

    public function on(Centre $centre): bool
    {
        return $this->updates->has(MoneyDayRules::UPDATE, $centre);
    }

    /** @return ?string Why this draft can not be closed yet. Null: nothing stands in the way */
    public function stops(StayFinal $of, Centre $centre): ?string
    {
        if (! $this->on($centre)) {
            return null;
        }

        if (! $this->begun()) {
            return 'Your hospital has not begun with real bills of stays yet. The page Money today says what is missing.';
        }

        if (! $this->needsLook()) {
            return null;
        }

        $look = $this->look($of->id);

        return match (true) {
            $look === null => 'This is one of the first bills. Somebody else has to look at it before.', ! $look->fine => 'A second person found something. Repair it, and save the draft again.', default => null
        };
    }

    /** A hospital that closed bills of stays before this page came goes on as it is. */
    public function begun(): bool
    {
        return MoneyBegin::query()->exists() || $this->before();
    }

    public function before(): bool
    {
        $first = MoneyBegin::query()->min('created_at');

        return StayFinal::query()->whereNotNull('bill_id')->when($first !== null, fn ($q) => $q->where('closed_at', '<', $first))->exists();
    }

    /** How many bills were closed since the beginning. */
    public function closed(): int
    {
        $begin = MoneyBegin::query()->orderBy('id')->first();

        return $begin === null ? 0 : StayFinal::query()->whereNotNull('bill_id')->where('closed_at', '>=', $begin->created_at)->count();
    }

    public function needsLook(): bool
    {
        return MoneyBegin::query()->exists() && $this->closed() < (MoneyPlan::query()->orderByDesc('id')->first()->looks ?? 0);
    }

    public function look(string $final): ?BillLook
    {
        return BillLook::query()->where('final_id', $final)->orderByDesc('id')->first();
    }

    /** Of the list and every tick. When one changes, an old name does not count any more. */
    public static function print(): string
    {
        return hash('sha256', json_encode([MoneyPlan::query()->max('id'), MoneyTick::query()->max('id')], JSON_THROW_ON_ERROR));
    }
}
