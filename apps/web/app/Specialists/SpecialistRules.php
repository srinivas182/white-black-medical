<?php

declare(strict_types=1);

namespace App\Specialists;

/**
 * Words and limits for teeth, eyes and therapy, from packages/domain/specialists.json.
 *
 * @phpstan-type Find array{key: string, title: string, look: string, surfaces: bool, words?: bool}
 * @phpstan-type Job array{key: string, title: string, surfaces: bool, makes?: string, settles?: list<string>, mouth?: bool, words?: bool, twice?: bool}
 */
final readonly class SpecialistRules
{
    /** @var array<string, mixed> */
    public array $teeth;

    /** @var array<string, mixed> */
    public array $eyes;

    /** @var array<string, mixed> */
    public array $therapy;

    /** @var array<string, Find> */
    public array $finds;

    /** @var array<string, Job> */
    public array $jobs;

    public function __construct(string $file)
    {
        $data = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        $this->teeth = $data['teeth'];
        $this->eyes = $data['eyes'];
        $this->therapy = $data['therapy'];
        $this->finds = array_column($this->teeth['finds'], null, 'key');
        $this->jobs = array_column($this->teeth['jobs'], null, 'key');
    }

    /** FDI, ISO 3950: 11 to 48 for adults, 51 to 85 for milk teeth. */
    public static function isTooth(int $n): bool
    {
        [$corner, $place] = [intdiv($n, 10), $n % 10];

        return $place >= 1 && (($corner >= 1 && $corner <= 4 && $place <= 8) || ($corner >= 5 && $corner <= 8 && $place <= 5));
    }
}
