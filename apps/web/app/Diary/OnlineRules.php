<?php

declare(strict_types=1);

namespace App\Diary;

/** The numbers in packages/domain/online-hours.json. The screens read the same file. */
final readonly class OnlineRules
{
    /** @var array<string, int|list<int>> */
    private array $all;

    public function __construct()
    {
        /** @var array<string, int|list<int>> $all */
        $all = json_decode((string) file_get_contents(base_path('../../packages/domain/online-hours.json')), true, flags: JSON_THROW_ON_ERROR);
        $this->all = $all;
    }

    public function number(string $key): int
    {
        $n = $this->all[$key];

        return is_int($n) ? $n : 0;
    }

    /** @return list<int> */
    public function minutes(): array
    {
        $list = $this->all['nowMinutes'];

        return is_array($list) ? $list : [];
    }
}
