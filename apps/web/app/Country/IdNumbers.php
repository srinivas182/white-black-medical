<?php

declare(strict_types=1);

namespace App\Country;

use App\Patients\SouthAfricanId;

/** The number on the paper of a person: the one of this country, a passport, or none. */
final class IdNumbers
{
    /** @return list<string> */
    public static function kinds(Country $country): array
    {
        return [...($country->id === null ? [] : [$country->id['kind']]), 'passport', 'none'];
    }

    public static function clean(string $typed): string
    {
        return preg_replace('/\s/', '', $typed) ?? '';
    }

    /** Null: this kind of paper is not looked at, or it fits. Else what to say, in the words of the form. */
    public static function mistake(Country $country, string $kind, string $number): ?string
    {
        $id = mb_strtoupper(self::clean($number));

        if ($country->id === null || $kind !== $country->id['kind'] || (preg_match("/{$country->id['pattern']}/", $id) === 1 && ($kind !== 'za' || SouthAfricanId::isValid($id)))) {
            return null;
        }

        return 'This ID number has a typing mistake. '.($kind === 'za' ? 'Check all 13 numbers.' : $country->id['hint']);
    }

    /** Some numbers hold the birth date. All others fit each day. */
    public static function fitsBirthDate(string $kind, string $number, string $birthDate): bool
    {
        return $kind !== 'za' || SouthAfricanId::matchesBirthDate(self::clean($number), $birthDate);
    }
}
