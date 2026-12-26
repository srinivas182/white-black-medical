<?php

declare(strict_types=1);

namespace App\Updates;

use App\Centres\Centre;
use App\Shop\Vendor;
use Illuminate\Support\Collection;
use Throwable;

/** Asks whether a centre, or a vendor, has a new function now. Read once per request, so "back" counts from the next page on. */
final class Updates
{
    /** @var ?Collection<string, Update> */
    private ?Collection $rows = null;

    public function __construct(private readonly UpdateRules $rules) {}

    public function has(string $key, Centre|Vendor $centre): bool
    {
        $row = $this->rows()->get($key);

        return $row !== null && $this->rules->isFor($key, $centre) && self::inside($row, $centre);
    }

    /** @return list<string> */
    public function of(Centre|Vendor $centre): array
    {
        return array_values(array_filter(array_keys($this->rules->all), fn (string $key): bool => $this->has($key, $centre)));
    }

    /** @return Collection<string, Update> Out now, and not yet with everybody for good */
    public function out(): Collection
    {
        return $this->rows()->filter(fn (Update $u): bool => $u->isOut() && isset($this->rules->all[$u->key]));
    }

    /** @return Collection<string, Update> */
    public function rows(): Collection
    {
        return $this->rows ??= Update::query()->get()->keyBy('key')->toBase();
    }

    public function forget(): void
    {
        $this->rows = null;
    }

    public static function inside(Update $row, Centre|Vendor $centre): bool
    {
        return match ($row->state) {
            'done' => true,
            'running', 'paused' => self::reached($row, $centre),
            default => false,
        };
    }

    /** Would have it, or had it before it went back. */
    public static function reached(Update $row, Centre|Vendor $centre): bool
    {
        // A practice centre has what the real one has.
        $id = $centre instanceof Centre ? ($centre->practice_of ?? $centre->id) : $centre->id;

        if (in_array($id, $row->first, true) || $row->percent >= 100) {
            return true;
        }

        return match ($centre->news_pace) {
            'first' => $row->percent > 0,
            'last' => false,
            default => UpdateRules::place($row->key, $id) < $row->percent,
        };
    }

    /** Counting may never break a page. */
    public static function quietly(callable $work): void
    {
        try {
            $work();
        } catch (Throwable $e) {
            report($e);
        }
    }
}
