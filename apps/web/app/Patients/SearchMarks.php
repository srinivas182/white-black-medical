<?php

declare(strict_types=1);

namespace App\Patients;

use App\Security\CentreKeys;
use App\Tenancy\CentreContext;
use Illuminate\Support\Str;

/**
 * Finds locked data without opening it. A mark is a keyed hash. The key belongs to the centre,
 * so marks of two centres can never be compared.
 */
final readonly class SearchMarks
{
    private const int LONGEST = 12;

    public function __construct(private CentreKeys $keys, private CentreContext $context) {}

    public function of(string $kind, string $value): string
    {
        $key = hash_hmac('sha256', 'search', $this->keys->for($this->context->requireCentreId())->getKey(), true);

        return substr(hash_hmac('sha256', "{$kind}:{$value}", $key), 0, 32);
    }

    /**
     * A mark for each beginning of each name, so "Khu" finds Khumalo.
     *
     * @return list<string>
     */
    public function names(string ...$names): array
    {
        $marks = [];

        foreach (self::words(implode(' ', $names)) as $word) {
            for ($length = 2; $length <= min(mb_strlen($word), self::LONGEST); $length++) {
                $marks[$this->of('name', mb_substr($word, 0, $length))] = true;
            }
        }

        return array_keys($marks);
    }

    /**
     * The marks that all have to fit for what somebody typed.
     *
     * @return list<string>
     */
    public function typed(string $text): array
    {
        return array_map(fn (string $w): string => $this->of('name', mb_substr($w, 0, self::LONGEST)), array_values(array_filter(self::words($text), fn (string $w): bool => mb_strlen($w) >= 2)));
    }

    /**
     * Without accents, capitals and signs: "Van der Mérwe" is van, der, merwe.
     *
     * @return list<string>
     */
    public static function words(string $text): array
    {
        return array_values(array_filter(explode(' ', trim(preg_replace('/[^\p{L}]+/u', ' ', mb_strtolower(Str::ascii($text))) ?? ''))));
    }
}
