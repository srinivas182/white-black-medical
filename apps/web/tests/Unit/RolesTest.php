<?php

declare(strict_types=1);

it('holds the 68 agreed roles in the agreed apps', function (): void {
    $roles = json_decode((string) file_get_contents(__DIR__.'/../../../../packages/domain/roles.json'), true, flags: JSON_THROW_ON_ERROR);
    $apps = array_count_values(array_column($roles, 'app'));

    expect(array_column($roles, 'number'))->toBe(range(1, 68))
        ->and(array_unique(array_column($roles, 'key')))->toHaveCount(68)
        ->and($apps['care'])->toBe(40)
        ->and($apps['delivery'])->toBe(6)
        ->and($apps['patient'])->toBe(3);
});

it('opens real roles in every package', function (string $package, string $role): void {
    expect(roleBook()->roleKeysOf($package))->toContain('centre-owner', 'receptionist', $role);
})->with([['solo-gp', 'nurse'], ['centre', 'midwife'], ['diagnostics', 'pathologist'], ['hospital', 'surgeon']]);
