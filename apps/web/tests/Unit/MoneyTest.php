<?php

declare(strict_types=1);

use App\Country\Country;
use App\Prices\Money;

it('reads amounts the way people type them', function (string $typed, int $cents): void {
    expect(Money::parse($typed))->toBe($cents);
})->with([['520', 52000], ['R 520', 52000], ['1 520,5', 152050], ['1520.05', 152005], ['0', 0]]);

it('refuses an amount it could read in two ways', function (string $typed): void {
    Money::parse($typed);
})->with(['1,520', '1.520,00', '-5', '', 'free', '5200000'])->throws(InvalidArgumentException::class);

it('finds the VAT inside a price, rounded half up', function (int $cents, int $vat): void {
    expect(Money::vatInside($cents, 1500))->toBe($vat);
})->with([[11500, 1500], [52000, 6783], [100, 13], [0, 0], [23, 3]]);

it('has no VAT at rate zero', fn () => expect(Money::vatInside(52000, 0))->toBe(0));

it('raises and rounds to a step', function (int $cents, int $percent, int $step, int $then): void {
    expect(Money::raise($cents, $percent, $step))->toBe($then);
})->with([[52000, 650, 500, 55500], [52000, 650, 100, 55400], [52000, -1000, 1000, 47000], [10000, 50, 100, 10100], [10000, 49, 100, 10000]]);

it('writes amounts for people', function (): void {
    expect(Money::text(152050))->toBe('R1 520,50')->and(Money::text(52000))->toBe('R520');
});

it('takes the VAT rate of the day', function (): void {
    expect(Country::of('ZA')->vatRateOn('2026-12-24'))->toBe(1500)->and(Country::of('ZA')->vatRateOn('2018-03-31'))->toBe(0);
});
