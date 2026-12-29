<?php

declare(strict_types=1);

namespace App\SecondSite;

/**
 * Limits and steps, from packages/domain/second-site.json.
 *
 * @phpstan-type PlanStep array{title: string, text: string, command?: string}
 */
final readonly class SiteRules
{
    public int $behindSeconds;

    public int $filesMinutes;

    public int $diskFree;

    public int $clockSeconds;

    public int $permitSeconds;

    /** @var list<int> Minutes after we noticed it */
    public array $calls;

    public int $callAfterMinutes;

    public int $callAgainMinutes;

    /** @var array<string, array{key: string, title: string, todo: string}> */
    public array $checks;

    /** @var list<PlanStep> */
    public array $steps;

    public function __construct(string $file)
    {
        /** @var array{behindSeconds: int, filesMinutes: int, diskFree: int, clockSeconds: int, permitSeconds: int, calls: list<int>, callAfterMinutes: int, callAgainMinutes: int, checks: list<array{key: string, title: string, todo: string}>, steps: list<PlanStep>} $book */
        $book = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        [$this->behindSeconds, $this->filesMinutes, $this->diskFree, $this->clockSeconds, $this->permitSeconds] = [$book['behindSeconds'], $book['filesMinutes'], $book['diskFree'], $book['clockSeconds'], $book['permitSeconds']];
        [$this->calls, $this->callAfterMinutes, $this->callAgainMinutes, $this->steps] = [$book['calls'], $book['callAfterMinutes'], $book['callAgainMinutes'], $book['steps']];
        $this->checks = array_column($book['checks'], null, 'key');
    }
}
