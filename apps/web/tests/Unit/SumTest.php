<?php

declare(strict_types=1);

use App\Bills\Sum;

it('reads rand and percent, and rounds half up', function (string $typed, int $total, int $cents): void {
    expect(Sum::discount($typed, $total))->toBe($cents);
})->with([['', 52000, 0], ['R50', 52000, 5000], ['10%', 52000, 5200], ['12,5 %', 333, 42], ['100%', 1, 1]]);

it('refuses a discount that is not clear or too big', function (string $typed): void {
    Sum::discount($typed, 52000);
})->with(['1,520', 'half', '101%', '600'])->throws(InvalidArgumentException::class);

it('spreads a discount without losing a cent', function (): void {
    expect(Sum::spread(100, [3333, 3333, 3334]))->toBe([33, 33, 34])
        ->and(Sum::spread(10, [1, 1, 1, 7]))->toBe([1, 1, 1, 7])
        ->and(Sum::spread(0, [0, 0]))->toBe([0, 0]);

    for ($i = 0; $i < 200; $i++) {
        $amounts = array_map(fn (): int => random_int(0, 90_000), range(1, random_int(1, 9)));
        $discount = random_int(0, array_sum($amounts));
        $parts = Sum::spread($discount, $amounts);
        expect(array_sum($parts))->toBe($discount);
        array_map(fn (int $p, int $a) => expect($p)->toBeLessThanOrEqual($a), $parts, $amounts);
    }
});
