<?php

declare(strict_types=1);

namespace App\Checks;

/** Numbers and words of packages/domain/checks.json. */
final readonly class ChecksRules
{
    /** @var list<string> */
    public array $likely;

    /** @var list<string> */
    public array $bad;

    /** @var array<int, string> After how many days somebody looks again */
    public array $again;

    /** @var array<string, int> */
    private array $numbers;

    public function __construct(string $file)
    {
        /** @var array{likely: list<string>, bad: list<string>, again: array<int, string>, high: int} $d */
        $d = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        [$this->likely, $this->bad, $this->again] = [$d['likely'], $d['bad'], $d['again']];
        $this->numbers = array_filter($d, is_int(...));
    }

    public function number(string $key): int
    {
        return $this->numbers[$key];
    }

    /** @return 'high'|'middle'|'low' */
    public function level(int $size): string
    {
        return $size >= $this->number('high') ? 'high' : ($size >= $this->number('middle') ? 'middle' : 'low');
    }
}
