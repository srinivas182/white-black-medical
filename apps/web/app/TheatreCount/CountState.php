<?php

declare(strict_types=1);

namespace App\TheatreCount;

use Illuminate\Support\Collection;

/**
 * What the lines of a count say together. No list, no switch, no clock: only the lines.
 *
 * @phpstan-type Off array{name: string, found: int, want: int}
 */
final readonly class CountState
{
    /**
     * @param  'none'|'open'|'wrong'|'settled'|'right'|'without'  $state
     * @param  array<string, int>  $want  Name => how many were put in
     * @param  list<Off>  $off  What did not fit in the last count
     */
    private function __construct(public string $state, public array $want, public array $off, public ?CountLine $last) {}

    /** @param  Collection<int, CountLine>  $lines */
    public static function of(Collection $lines): self
    {
        $gone = $lines->where('kind', 'undo')->map(fn (CountLine $l): int => (int) $l->body['of'])->all();
        $want = [];

        foreach ($lines->where('kind', 'in') as $l) {
            foreach (in_array($l->id, $gone, true) ? [] : $l->body['items'] as $i) {
                $want[$i['name']] = ($want[$i['name']] ?? 0) + (int) $i['n'];
            }
        }

        $last = $lines->whereIn('kind', ['in', 'undo', 'count', 'settle', 'without'])->last();
        $count = $lines->where('kind', 'count')->last();
        $off = $count === null ? [] : array_values(array_filter($count->body['found'], fn (array $f): bool => $f['found'] !== $f['want']));
        $final = (bool) ($count?->body['last'] ?? false);
        $state = match ($last?->kind) {
            null => 'none',
            // Right is only the last count, after everything that was put in.
            'count' => $off !== [] ? 'wrong' : ($final ? 'right' : 'open'),
            'settle' => $final ? 'settled' : 'open',
            'without' => 'without',
            default => 'open',
        };

        return new self($state, $want, in_array($last?->kind, ['count', 'settle'], true) ? $off : [], $last);
    }

    /** May the note be signed? Not that nothing was left behind: no count can say that. */
    public function closes(): bool
    {
        return in_array($this->state, ['right', 'settled', 'without'], true);
    }

    public function words(): string
    {
        return implode('. ', array_map(fn (array $o): string => "{$o['name']}: {$o['found']} counted, {$o['want']} put in", $this->off));
    }
}
