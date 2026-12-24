<?php

declare(strict_types=1);

use App\Patients\SouthAfricanId;

it('knows a right number from a typing mistake', function (string $id, bool $right): void {
    expect(SouthAfricanId::isValid($id))->toBe($right);
})->with([['7503305044089', true], ['7503305044098', false], ['750330504408', false], ['7513305044086', false], ['abcdefghijklm', false]]);

it('compares the number with the birth date', function (): void {
    expect(SouthAfricanId::matchesBirthDate('7503305044089', '1975-03-30'))->toBeTrue()
        ->and(SouthAfricanId::matchesBirthDate('7503305044089', '1975-03-29'))->toBeFalse()
        ->and(SouthAfricanId::clean(' 750330 5044 08 9'))->toBe('7503305044089');
});
