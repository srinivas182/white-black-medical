<?php

declare(strict_types=1);

namespace App\Launch;

/**
 * The three doors before real people, from packages/domain/launch.json.
 *
 * @phpstan-type Door array{key: string, title: string, note: string, open: string, shut: string}
 * @phpstan-type Check array{key: string, door: string, auto: bool, title: string, note: string}
 */
final readonly class LaunchRules
{
    /** @var list<Door> */
    public array $doors;

    /** @var list<Check> */
    public array $checks;

    /** How many people have to say yes. */
    public int $yes;

    public int $pilotCentres;

    public int $appsAfterDays;

    public int $quietDays;

    public function __construct(string $file)
    {
        /** @var array{doors: list<Door>, checks: list<Check>, yes: int, pilotCentres: int, appsAfterDays: int, quietDays: int} $book */
        $book = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        $this->doors = $book['doors'];
        $this->checks = $book['checks'];
        $this->yes = $book['yes'];
        $this->pilotCentres = $book['pilotCentres'];
        $this->appsAfterDays = $book['appsAfterDays'];
        $this->quietDays = $book['quietDays'];
    }

    /** @return Check */
    public function byHand(string $key): array
    {
        return array_column(array_filter($this->checks, fn (array $c): bool => ! $c['auto']), null, 'key')[$key] ?? abort(404);
    }
}
