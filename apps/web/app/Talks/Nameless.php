<?php

declare(strict_types=1);

namespace App\Talks;

use App\Patients\Patient;
use Illuminate\Support\Carbon;

/**
 * Looks for words that tell who somebody is. "Must" goes out. "Maybe" has to be read again by a person.
 * It finds what can be found by rule. A story that only one person in a town has, it cannot find.
 */
final class Nameless
{
    private const string MONTHS = 'jan(?:uary|uarie)?|feb(?:ruary|ruarie)?|mar(?:ch)?|maart|apr(?:il)?|may|mei|jun(?:e|ie)?|jul(?:y|ie)?|aug(?:ust|ustus)?|sep(?:t(?:ember)?)?|oct(?:ober)?|okt(?:ober)?|nov(?:ember)?|dec(?:ember)?|des(?:ember)?';

    /** @return array{must: list<string>, maybe: list<string>} */
    public static function look(string $words, Patient $patient, string $centre): array
    {
        $must = $maybe = [];
        $has = fn (string $pattern): bool => preg_match($pattern, $words) === 1;
        $names = array_filter(preg_split('/[\s-]+/u', $patient->name()) ?: [], fn (string $n): bool => mb_strlen($n) > 2);

        foreach ($names as $name) {
            $has('/(?<!\pL)'.preg_quote($name, '/').'(?!\pL)/iu') && $must[] = "the name \"{$name}\"";
        }

        $has('/\+?\d(?:[ -]?\d){8,}/') && $must[] = 'a phone or ID number';
        $has('/[^\s@]+@[^\s@]+\.\w+/') && $must[] = 'an e-mail address';
        $has('/\bfile\s*(?:number|no\.?|nr\.?|#)?\s*'.$patient->file_number.'\b/i') && $must[] = 'the file number';
        mb_strlen($centre) > 3 && $has('/'.preg_quote($centre, '/').'/iu') && $must[] = 'the name of your centre';
        $born = Carbon::parse($patient->birth_date);

        foreach (['Y-m-d', 'd/m/Y', 'j/n/Y', 'd.m.Y', 'd-m-Y', 'j F Y', 'j M Y'] as $form) {
            if (str_contains(mb_strtolower($words), mb_strtolower($born->format($form)))) {
                $must[] = 'the birth date';
                break;
            }
        }

        $has('#\b\d{1,2}[/.-]\d{1,2}[/.-]\d{2,4}\b|\b\d{4}-\d{2}-\d{2}\b|\b\d{1,2}(?:st|nd|rd|th)?\s+(?:'.self::MONTHS.')\b|\b(?:'.self::MONTHS.')\s+\d{1,2}\b#iu') && $maybe[] = 'a date. "Three weeks ago" says enough';
        $has('/\b(?:street|road|avenue|straat|weg|township|village|suburb|farm|(?:lives|living|stays|born|works?|working)\s+(?:in|at|for|near))\b/iu') && $maybe[] = 'a place, a home or a job';
        $has('/\b(?:school|church|university|police|soldier|teacher|pastor|player|singer|politician|mayor|famous|well[- ]known|celebrity|newspaper|on tv)\b/iu') && $maybe[] = 'work or something that people know';
        $has('/\b(?:rare|only (?:one|case)|first case|twins?|triplets?)\b/iu') && $maybe[] = 'something rare. In a small town that is as good as a name';
        $has('/\b(?:9\d|1[01]\d)\s*(?:-|\s)?(?:years?|yrs?|yo|jaar)\b/iu') && $maybe[] = 'a very high age';

        return ['must' => array_values(array_unique($must)), 'maybe' => $maybe];
    }

    /** Whole years. Very old people are few, so they share one group. */
    public static function age(Patient $patient, Carbon $today, int $old): string
    {
        $born = Carbon::parse($patient->birth_date);
        $years = (int) $born->diffInYears($today);

        return match (true) {
            $years >= $old => "{$old} years or older",
            $years >= 2 => "{$years} years",
            default => (int) $born->diffInMonths($today).' months',
        };
    }
}
