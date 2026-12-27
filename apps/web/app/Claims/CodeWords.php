<?php

declare(strict_types=1);

namespace App\Claims;

/** Reads the words of a note or of a code: which count, which are said to be absent, and if somebody is not sure. Pure rules of our own, no outside service. */
final readonly class CodeWords
{
    /** @var array<string, true> */
    private array $skip;

    /** @var array<string, true> */
    private array $no;

    /** @var array<string, true> */
    private array $yesAgain;

    /** @var array<string, true> */
    private array $unsure;

    /** @var list<string> */
    public array $refusals;

    /** @var list<string> */
    public array $changes;

    /** @var array<string, int> */
    private array $numbers;

    public function __construct(string $file)
    {
        /** @var array{no: list<string>, yesAgain: list<string>, unsure: list<string>, skip: list<string>, refusals: list<string>, changes: list<string>, days: int, weeks: int, mostWords: int, mostLines: int, mostGroups: int, mostOptions: int, keepFrom: int, sameFrom: int, pastMost: int, pastFrom: int, exampleFrom: int, examplesMost: int} $d */
        $d = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        $set = fn (array $words): array => array_fill_keys($words, true);
        [$this->skip, $this->no, $this->yesAgain, $this->unsure, $this->refusals, $this->changes] = [$set($d['skip']), $set($d['no']), $set($d['yesAgain']), $set($d['unsure']), $d['refusals'], $d['changes']];
        $this->numbers = array_filter($d, is_int(...));
    }

    public function number(string $key): int
    {
        return $this->numbers[$key];
    }

    /**
     * Each word once. "no" when the text says that it is absent, for example fever in "no fever".
     *
     * @return array<string, array{said: string, no: bool}> By the root of the word
     */
    public function read(string $text): array
    {
        preg_match_all("/[\p{L}\p{N}']+|[.,;:!?()\n]/u", mb_strtolower($text), $parts);
        $found = [];
        $absent = false;

        foreach ($parts[0] as $part) {
            if (preg_match('/^[^\p{L}\p{N}]/u', $part) === 1 || isset($this->yesAgain[$part])) {
                $absent = false;

                continue;
            }

            if (isset($this->no[$part])) {
                $absent = true;

                continue;
            }

            if (isset($this->skip[$part]) || isset($this->unsure[$part]) || mb_strlen($part) < 3 || ctype_digit($part)) {
                continue;
            }

            $root = self::root($part);
            // Said once that it is there: then it is there.
            $here = array_key_exists($root, $found) ? $found[$root] : ['said' => $part, 'no' => true];
            $found[$root] = ['said' => $here['said'], 'no' => $absent && $here['no']];
        }

        return $found;
    }

    public function isUnsure(string $text): bool
    {
        preg_match_all('/[\p{L}]+/u', mb_strtolower($text), $words);

        return str_contains($text, '?') || array_filter($words[0], fn (string $w): bool => isset($this->unsure[$w])) !== [];
    }

    /** The beginning that forms of one word share: diabetes and diabetic, eye and eyes. */
    public static function root(string $word): string
    {
        $long = mb_strlen($word);

        if ($long >= 4 && str_ends_with($word, 's') && ! str_ends_with($word, 'ss')) {
            $word = mb_substr($word, 0, --$long);
        }

        return $long >= 7 ? mb_substr($word, 0, max(6, $long - 2)) : $word;
    }

    public static function same(string $one, string $other): bool
    {
        return $one === $other || (min(mb_strlen($one), mb_strlen($other)) >= 6 && (str_starts_with($one, $other) || str_starts_with($other, $one)));
    }
}
