<?php

declare(strict_types=1);

namespace App\GoingHome;

/**
 * Which words belong to which line, and in which languages a page can be read as a whole. Plain functions.
 *
 * @phpstan-type Line array{key: string, kind: string, words: string, day?: string, time?: ?string, phone?: string}
 */
final readonly class HomeText
{
    /**
     * The English of every line, with the heading of every part that is used.
     *
     * @param  list<Line>  $lines
     * @param  array<string, string>  $kinds
     * @return array<string, string>
     */
    public static function english(array $lines, array $kinds): array
    {
        $out = [];

        foreach ($kinds as $kind => $title) {
            foreach ($lines as $l) {
                if ($l['kind'] === $kind) {
                    $out["title.{$kind}"] ??= $title;
                    $out[$l['key']] = $l['words'];
                }
            }
        }

        return $out;
    }

    /**
     * Words count only while the English beside them is the same to the letter. One changed word in English, and the line has to be written again.
     *
     * @param  array<string, string>  $english
     * @param  list<array{en: array<string, string>, words: array<string, string>}>  $bodies  The one that counts more comes later
     * @return array<string, string>
     */
    public static function cover(array $english, array $bodies): array
    {
        $out = [];

        foreach ($english as $key => $words) {
            foreach ($bodies as $b) {
                if (($b['en'][$key] ?? null) === $words && isset($b['words'][$key])) {
                    $out[$key] = $b['words'][$key];
                }
            }
        }

        return $out;
    }
}
