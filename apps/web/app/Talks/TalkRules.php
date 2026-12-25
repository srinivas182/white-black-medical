<?php

declare(strict_types=1);

namespace App\Talks;

/** Numbers and words from packages/domain/talk.json. The screens read the same file. */
final readonly class TalkRules
{
    /** @var array{rules: array<string, int>, kinds: array<string, array<string, string>>, shows: array<string, string>, known: array<string, string>, yesBy: array<string, string>, yesHow: array<string, string>, ends: array<string, array{title: string}>, promises: list<array{title: string, text: string}>} */
    private array $data;

    public function __construct(string $file)
    {
        $this->data = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
    }

    public function number(string $key): int
    {
        return $this->data['rules'][$key];
    }

    /**
     * @param  'kinds'|'shows'|'known'|'yesBy'|'yesHow'|'ends'  $list
     * @return list<string>
     */
    public function keys(string $list): array
    {
        return array_map(strval(...), array_keys($this->data[$list]));
    }

    /** @param  'shows'|'known'|'yesBy'|'yesHow'|'ends'  $list */
    public function title(string $list, string $key): string
    {
        $found = $this->data[$list][$key];

        return is_array($found) ? $found['title'] : $found;
    }

    /** "mp 012 3456" and "MP0123456" are the same number. */
    public static function plain(string $number): string
    {
        return (string) preg_replace('/[^A-Z0-9]/', '', strtoupper($number));
    }

    /** Letters of the register and five to eight digits, as the council writes them. We cannot see from it if somebody is registered. */
    public static function looksRight(string $number): bool
    {
        return preg_match('/^[A-Z]{2,4}\d{5,8}$/', self::plain($number)) === 1;
    }
}
