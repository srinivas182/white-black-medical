<?php

declare(strict_types=1);

namespace App\Words;

/**
 * All English texts for patients, the places where they stand, and the languages. Files in packages/domain/words.
 *
 * @phpstan-type Word array{id: string, place: string, en: string, careful?: bool, message?: string}
 * @phpstan-type Place array{key: string, title: string, core: bool, careful: bool}
 * @phpstan-type Language array{key: string, title: string}
 */
final class WordRules
{
    /** @var ?array<string, Word> */
    private ?array $words = null;

    /** @var ?array<string, Place> */
    private ?array $places = null;

    /** @var ?array<string, Language> */
    private ?array $languages = null;

    /** @var array<string, array<string, string>> Language, English, our own first try */
    private array $drafts = [];

    // Read when somebody asks: most pages never need the long list.
    public function __construct(private readonly string $folder) {}

    /** @return array<string, Word> By id, in the order of the places */
    public function words(): array
    {
        if ($this->words === null) {
            /** @var list<Word> $list */
            $list = $this->file('catalogue');
            $this->words = array_column($list, null, 'id');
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
            $this->languages = array_column($list, null, 'key');
        }

        return $this->languages;
    }

    /** Another version of the program has other texts. */
    public function mark(string $lang): string
    {
        return hash('crc32b', (string) json_encode(array_map(fn (string $f): array => is_file($f) ? [filemtime($f), filesize($f)] : [], ["{$this->folder}/catalogue.json", "{$this->folder}/{$lang}.json"])));
    }

    /** @return array<string, string> English to our own first try. Written by us, checked by nobody. */
    public function drafts(string $lang): array
    {
        /** @var array<string, string> $found */
        $found = $this->drafts[$lang] ??= isset($this->languages()[$lang]) && is_file("{$this->folder}/{$lang}.json") ? $this->file($lang) : [];

        return $found;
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
