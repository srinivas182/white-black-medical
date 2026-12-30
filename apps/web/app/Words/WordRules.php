<?php

declare(strict_types=1);

namespace App\Words;

use Closure;

/**
 * All English texts for patients, the places where they stand, and the languages. Files in packages/domain/words.
 *
 * @phpstan-type Word array{id: string, place: string, en: string, careful?: bool, message?: string}
 * @phpstan-type Place array{key: string, title: string, core: bool, careful: bool}
 * @phpstan-type Language array{key: string, title: string}
 */
final class WordRules
{
    /** Of Testland. Never on the live system, because that country is not there. */
    public const string MADE_UP = 'xt';

    /** @var ?array<string, Word> */
    private ?array $words = null;

    /** @var ?array<string, Place> */
    private ?array $places = null;

    /** @var ?array<string, Language> */
    private ?array $languages = null;

    /** @var array<string, array<string, string>> Language, English, our own first try */
    private array $drafts = [];

    /**
     * Read when somebody asks: most pages never need the long list.
     *
     * @param  ?Closure(): list<Word>  $more  Texts that do not stand in a file, because a doctor can change them
     * @param  ?Closure(): list<string>  $only  The languages of this country, of those in the file
     * @param  ?Closure(): list<Language>  $added  Languages that HQ has added
     */
    public function __construct(private readonly string $folder, private readonly ?Closure $more = null, private readonly ?Closure $only = null, private readonly ?Closure $added = null) {}

    /** @return array<string, Word> By id, in the order of the places */
    public function words(): array
    {
        if ($this->words === null) {
            /** @var list<Word> $list */
            $list = $this->file('catalogue');
            $this->words = array_column($list, null, 'id') + array_column($this->more === null ? [] : ($this->more)(), null, 'id');
        }

        return $this->words;
    }

    /** @return array<string, Place> */
    public function places(): array
    {
        if ($this->places === null) {
            /** @var list<Place> $list */
            $list = $this->file('places');
            $this->places = array_column($list, null, 'key');
        }

        return $this->places;
    }

    /** @return array<string, Language> */
    public function languages(): array
    {
        if ($this->languages === null) {
            /** @var list<Language> $list */
            $list = $this->file('languages');
            $only = $this->only === null ? null : ($this->only)();
            $here = array_filter($list, fn (array $l): bool => $only === null || in_array($l['key'], $only, true));
            $this->languages = array_column([...$here, ...($this->added === null ? [] : ($this->added)())], null, 'key');
        }

        return $this->languages;
    }

    /** A doctor changed one of the texts that stand in no file, or HQ added a language. */
    public function forget(): void
    {
        $this->words = null;
        $this->languages = null;
    }

    /** Another version of the program has other texts. */
    public function mark(string $lang): string
    {
        return hash('crc32b', (string) json_encode(array_map(fn (string $f): array => is_file($f) ? [filemtime($f), filesize($f)] : [], ["{$this->folder}/catalogue.json", "{$this->folder}/{$lang}.json"])).json_encode($this->more === null ? [] : ($this->more)()));
    }

    /** @return array<string, string> English to our own first try. Written by us, checked by nobody. */
    public function drafts(string $lang): array
    {
        if ($lang === self::MADE_UP) {
            return $this->drafts[$lang] ??= isset($this->languages()[$lang]) ? array_map(self::pretend(...), array_column($this->words(), 'en', 'en')) : [];
        }

        /** @var array<string, string> $found */
        $found = $this->drafts[$lang] ??= isset($this->languages()[$lang]) && is_file("{$this->folder}/{$lang}.json") ? $this->file($lang) : [];

        return $found;
    }

    /**
     * The language of the made-up country. It is English with other letters and a third longer.
     * What stands in plain English on a page there never goes through our list, and what is cut off would be cut off in a real language too.
     */
    private static function pretend(string $en): string
    {
        $parts = preg_split('/(\{\w+\})/', $en, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$en];
        $text = implode('', array_map(fn (string $p): string => str_starts_with($p, '{') ? $p : strtr($p, ['a' => 'à', 'e' => 'ë', 'i' => 'î', 'o' => 'ö', 'u' => 'ü', 'n' => 'ñ', 'A' => 'Â', 'E' => 'Ê', 'O' => 'Ö']), $parts));

        return $text.str_repeat('~', max(1, intdiv(mb_strlen($en), 6)));
    }

    /** @return list<string> */
    public static function blanks(string $text): array
    {
        preg_match_all('/\{\w+\}/', $text, $found);
        $blanks = array_values(array_unique($found[0]));
        sort($blanks);

        return $blanks;
    }

    /** @return array<mixed> */
    private function file(string $name): array
    {
        return (array) json_decode((string) file_get_contents("{$this->folder}/{$name}.json"), true, flags: JSON_THROW_ON_ERROR);
    }
}
