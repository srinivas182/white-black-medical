<?php

declare(strict_types=1);

namespace App\Updates;

/** Reads the numbers of one step. "bad" goes back by itself, "ask" stops until a person has looked, "wait" is not enough use yet. */
final readonly class UpdateHealth
{
    /**
     * @param  array{pages: int, errors: int, slow: int}  $with
     * @param  array{pages: int, errors: int, slow: int}  $without
     */
    public function __construct(public string $verdict, public string $words, public array $with, public array $without, public int $wrong, public int $good) {}

    /**
     * @param  array{pages: int, errors: int, slow: int}  $with
     * @param  array{pages: int, errors: int, slow: int}  $without
     * @param  int  $wrong  Centres that say something is wrong
     */
    public static function read(UpdateRules $rules, array $with, array $without, int $wrong, int $good): self
    {
        $a = self::part($with, 'errors');
        $b = self::part($without, 'errors');
        [$verdict, $words] = match (true) {
            $with['errors'] >= $rules->number('badErrors') && $a >= $b + $rules->number('badPoints') && $a >= $b * $rules->number('badTimes') => ['bad', 'Errors on '.self::percent($a).' of the pages, elsewhere on '.self::percent($b)],
            $wrong >= $rules->number('voiceCentres') => ['ask', "{$wrong} centres say that something is wrong"],
            $with['slow'] >= $rules->number('slowPages') && self::part($with, 'slow') >= self::part($without, 'slow') + $rules->number('slowPoints') => ['ask', self::percent(self::part($with, 'slow')).' of the pages are slow, elsewhere '.self::percent(self::part($without, 'slow'))],
            $with['pages'] < $rules->number('enoughPages') => ['wait', "{$with['pages']} of {$rules->number('enoughPages')} pages used, not enough to say"],
            default => ['good', 'Errors on '.self::percent($a).' of the pages, elsewhere on '.self::percent($b)],
        };

        return new self($verdict, $words, $with, $without, $wrong, $good);
    }

    /** @param array{pages: int, errors: int, slow: int} $of */
    public static function part(array $of, string $what): float
    {
        return $of['pages'] === 0 ? 0.0 : 100 * $of[$what] / $of['pages'];
    }

    private static function percent(float $n): string
    {
        return rtrim(rtrim(number_format($n, 1), '0'), '.').'%';
    }
}
