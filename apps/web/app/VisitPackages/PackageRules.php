<?php

declare(strict_types=1);

namespace App\VisitPackages;

/** The numbers and words in packages/domain/visit-package.json. The screens read the same file. */
final readonly class PackageRules
{
    /** @var array<string, mixed> */
    private array $all;

    public function __construct()
    {
        /** @var array<string, mixed> $all */
        $all = json_decode((string) file_get_contents(base_path('../../packages/domain/visit-package.json')), true, flags: JSON_THROW_ON_ERROR);
        $this->all = $all;
    }

    public function number(string $key): int
    {
        return is_int($this->all[$key] ?? null) ? $this->all[$key] : 0;
    }
}
