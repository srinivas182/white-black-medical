<?php

declare(strict_types=1);

use App\Diary\FreeTimes;
use Illuminate\Support\Carbon;

function cutDay(array $hours, array $taken, int $minutes, string $now = '2027-01-04 06:00'): array
{
    $at = fn (string $time): int => Carbon::parse("2027-01-05 {$time}", 'Africa/Johannesburg')->getTimestamp();

    return FreeTimes::cut(Carbon::parse('2027-01-05', 'Africa/Johannesburg'), $hours, array_map(fn (array $t): array => [$at($t[0]), $at($t[1])], $taken), $minutes, Carbon::parse($now, 'Africa/Johannesburg')->getTimestamp());
}

it('cuts working hours into times that fit', function (): void {
    expect(cutDay([['08:00', '09:00']], [], 15))->toBe(['08:00', '08:15', '08:30', '08:45'])
        ->and(cutDay([['08:00', '09:00']], [], 30))->toBe(['08:00', '08:15', '08:30'])
        ->and(cutDay([['08:00', '08:30']], [], 10))->toBe(['08:00', '08:10', '08:20'])
        ->and(cutDay([['08:00', '08:30'], ['14:00', '14:20']], [], 20))->toBe(['08:00', '14:00'])
        ->and(cutDay([['08:00', '08:10']], [], 15))->toBe([]);
});

it('leaves out times that touch another visit, and times that have passed', function (): void {
    expect(cutDay([['08:00', '09:00']], [['08:15', '08:30']], 15))->toBe(['08:00', '08:30', '08:45'])
        ->and(cutDay([['08:00', '09:00']], [['08:20', '08:25']], 30))->toBe(['08:30'])
        ->and(cutDay([['08:00', '09:00']], [], 15, '2027-01-05 08:20'))->toBe(['08:30', '08:45']);
});
