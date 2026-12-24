<?php

declare(strict_types=1);

namespace App\Patients;

/** YYMMDD SSSS C A Z. The last number is a check that catches typing mistakes. */
final class SouthAfricanId
{
    public static function clean(string $typed): string
    {
        return preg_replace('/\s/', '', $typed) ?? '';
    }

    public static function isValid(string $id): bool
    {
        if (preg_match('/^[0-9]{13}$/', $id) !== 1) {
            return false;
        }

        [$year, $month, $day] = array_map(intval(...), [substr($id, 0, 2), substr($id, 2, 2), substr($id, 4, 2)]);

        // The century is not in the number, so the day has to exist in one of the two.
        if (! checkdate($month, $day, 2000 + $year) && ! checkdate($month, $day, 1900 + $year)) {
            return false;
        }

        $sum = 0;

        foreach (str_split(strrev($id)) as $i => $digit) {
            $n = (int) $digit * ($i % 2 === 1 ? 2 : 1);
            $sum += $n > 9 ? $n - 9 : $n;
        }

        return $sum % 10 === 0;
    }

    /** @param  string  $birthDate  Y-m-d */
    public static function matchesBirthDate(string $id, string $birthDate): bool
    {
        return substr($id, 0, 6) === substr(str_replace('-', '', $birthDate), 2);
    }
}
