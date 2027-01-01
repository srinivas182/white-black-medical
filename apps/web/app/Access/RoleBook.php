<?php

declare(strict_types=1);

namespace App\Access;

use RuntimeException;

/**
 * The agreed roles and packages, read from packages/domain. A package opens groups of roles.
 *
 * @phpstan-type Role array{number: int, key: string, title: string, group: string, app: string, summary: string, menus: list<array{icon: string, title: string, area: string}>}
 * @phpstan-type Package array{key: string, title: string, groups: list<string>, per: string, modules: list<string>, price: int, for: string, gets: list<string>}
 * @phpstan-type Module array{key: string, title: string, what: string, built: bool, always: bool, price: int}
 */
final class RoleBook
{
    /** @var array<string, Role> */
    private readonly array $roles;

    /** @var array<string, Package> */
    private readonly array $packages;

    /** @var array<string, Module> */
    private readonly array $modules;

    public function __construct(string $folder)
    {
        /** @var list<Role> $roles */
        $roles = self::read("{$folder}/roles.json");
        /** @var list<Package> $packages */
        $packages = self::read("{$folder}/packages.json");

        /** @var list<Module> $modules */
        $modules = self::read("{$folder}/modules.json");

        $this->modules = array_column($modules, null, 'key');
        $this->roles = array_column($roles, null, 'key');
        $this->packages = array_column($packages, null, 'key');
    }

    /** @return list<string> */
    public function keys(): array
    {
        return array_keys($this->roles);
    }

    public function title(string $role): string
    {
        return $this->roles[$role]['title'] ?? $role;
    }

    /** @return list<Package> */
    public function packages(): array
    {
        return array_values($this->packages);
    }

    /** @return Package */
    public function package(string $key): array
    {
        return $this->packages[$key] ?? throw new RuntimeException("There is no package {$key}.");
    }

    /** @return list<Module> */
    public function modules(): array
    {
        return array_values($this->modules);
    }

    /** @return ?Module */
    public function module(string $key): ?array
    {
        return $this->modules[$key] ?? null;
    }

    public function packageTitle(string $package): string
    {
        return $this->packages[$package]['title'] ?? $package;
    }

    /** @return array<string, string> */
    public function packageTitles(): array
    {
        return array_map(fn (array $p): string => (string) $p['title'], $this->packages);
    }

    /** @return list<Role> */
    public function rolesOf(string $package): array
    {
        $groups = $this->packages[$package]['groups'] ?? [];

        return array_values(array_filter($this->roles, fn (array $role): bool => in_array($role['group'], $groups, true)));
    }

    /** @return list<string> */
    public function roleKeysOf(string $package): array
    {
        return array_column($this->rolesOf($package), 'key');
    }

    /** @return list<string> */
    public function roleKeysIn(string $group): array
    {
        return array_column(array_filter($this->roles, fn (array $role): bool => $role['group'] === $group), 'key');
    }

    /** @return list<mixed> */
    private static function read(string $file): array
    {
        $json = is_file($file) ? file_get_contents($file) : false;

        if ($json === false) {
            throw new RuntimeException("{$file} is missing.");
        }

        return json_decode($json, true, flags: JSON_THROW_ON_ERROR);
    }
}
