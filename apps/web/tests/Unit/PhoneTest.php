<?php

declare(strict_types=1);

use App\Identity\Phone;

it('reads one number in every way people type it', function (string $typed): void {
    expect((string) Phone::from($typed))->toBe('+27821234567');
})->with(['0821234567', '082 123 4567', '(082) 123-4567', '+27 82 123 4567', '0027821234567', '27821234567', '821234567', '82 123 4567', '+270821234567', '+27 (0)82 123 4567', '27 082 123 4567']);

it('refuses what is not a number of the country', function (string $typed): void {
    Phone::from($typed);
})->with(['', '082123456', '08212345678', '+44 7700 900123', '0021234567', 'abc'])->throws(InvalidArgumentException::class);

it('hides the middle of the number', function (): void {
    expect(Phone::from('0821234567')->masked())->toBe('+27 ** *** 4567');
});
