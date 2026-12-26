<?php

declare(strict_types=1);

namespace App\Moving;

use App\Start\StartRules;

/** A first idea which column is what. A person looks at it before anything goes on. */
final readonly class ColumnGuess
{
    public function __construct(private StartRules $rules) {}

    /**
     * @param  list<string>  $names
     * @return list<?string>
     */
    public function fields(array $names): array
    {
        $found = [];

        foreach ($names as $name) {
            $plain = trim((string) preg_replace('/[\s_]+/u', ' ', mb_strtolower(trim($name, " :*\t"))));
            $field = null;

            foreach ($this->rules->import['fields'] as $key => $about) {
                if (in_array($plain, array_map(fn (string $n): string => str_replace('_', ' ', $n), $about['names']), true) && ! in_array($key, $found, true)) {
                    $field = $key;

                    break;
                }
            }

            $found[] = $field;
        }

        // "Name" next to "Surname" is a first name. Alone it is the whole name.
        $first = array_search('first_name', $found, true);

        if ($first !== false && ! in_array('last_name', $found, true) && ! in_array('full_name', $found, true)) {
            $found[$first] = 'full_name';
        }

        return $found;
    }

    /**
     * 13/04/1980 can only be day first. 04/13/1980 can only be month first. When no day says it, a person chooses.
     *
     * @param  list<string>  $days
     * @return array{order: string, sure: bool}
     */
    public function order(array $days): array
    {
        $first = $second = $year = 0;

        foreach ($days as $day) {
            if (preg_match('/^(\d{4})\D\d{1,2}\D\d{1,2}|^\d{8}$/', trim($day)) === 1) {
                $year++;
            } elseif (preg_match('/^(\d{1,2})\D(\d{1,2})\D\d{2,4}/', trim($day), $m) === 1) {
                $first += (int) $m[1] > 12 ? 1 : 0;
                $second += (int) $m[2] > 12 ? 1 : 0;
            }
        }

        return match (true) {
            $first > 0 && $second === 0 => ['order' => 'dmy', 'sure' => true], $second > 0 && $first === 0 => ['order' => 'mdy', 'sure' => true],
            $second === 0 && $year > 0 && $year === count(array_filter($days, fn (string $d): bool => trim($d) !== '')) => ['order' => 'ymd', 'sure' => true],
            default => ['order' => 'dmy', 'sure' => false],
        };
    }
}
