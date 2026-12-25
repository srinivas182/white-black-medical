<?php

declare(strict_types=1);

namespace App\NoteHelp;

use App\Patients\Patient;

/** Takes out who it is, before words go to a service. Names in a sound cannot be taken out: the page asks people not to say them. */
final class Unnamed
{
    public static function text(string $words, Patient $patient): string
    {
        $names = array_filter(preg_split('/\\s+/u', $patient->name()) ?: [], fn (string $n): bool => mb_strlen($n) > 1);
        $words = $names === [] ? $words : (string) preg_replace('/\\b('.implode('|', array_map(fn (string $n): string => preg_quote($n, '/'), $names)).')\\b/iu', 'the patient', $words);

        // ID numbers and phone numbers, also with spaces.
        return (string) preg_replace('/\\+?\\d(?:[ -]?\\d){8,}/u', '(number)', (string) preg_replace('/\\b(the patient)(\\s+the patient)+\\b/iu', 'the patient', $words));
    }
}
