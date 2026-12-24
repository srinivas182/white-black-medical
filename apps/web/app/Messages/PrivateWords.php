<?php

declare(strict_types=1);

namespace App\Messages;

use Illuminate\Support\Str;

/**
 * Words that tell why somebody goes to a centre, in packages/domain/private-words.json.
 * A help for the person who writes, not a proof: no list knows every word in every language.
 */
final class PrivateWords
{
    private readonly string $pattern;

    public function __construct(string $file)
    {
        /** @var array{words: list<string>, starts: list<string>, parts: list<string>} $list */
        $list = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        $any = fn (array $words): string => implode('|', array_map(fn (string $w): string => str_replace(' ', '[\s-]+', preg_quote($w, '/')), $words));
        $this->pattern = "/\\b(?:(?:{$any($list['words'])})\\b|(?:{$any($list['starts'])})\\w*|\\w*(?:{$any($list['parts'])})\\w*)/";
    }

    /** The first word that tells too much, or null. */
    public function in(string $text): ?string
    {
        $plain = strtolower(Str::ascii($text));
        // Who pays is not a secret about health.
        $plain = (string) preg_replace('/\bmedical[\s-]+aids?\b/', ' ', $plain);
        // H.I.V. and H I V are the same word.
        $plain = (string) preg_replace('/\b([a-z])[.\s-](?=[a-z]\b)/', '$1', $plain);

        return preg_match($this->pattern, $plain, $found) === 1 ? $found[0] : null;
    }
}
