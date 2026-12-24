<?php

declare(strict_types=1);

namespace App\Messages;

use InvalidArgumentException;

/**
 * All texts we send, in packages/domain/messages.json. A text never names an illness, a service or a result.
 *
 * @phpstan-type Template array{key: string, title: string, kind: string, ways: list<string>, text: string}
 */
final class Templates
{
    /** @var array<string, Template> */
    private readonly array $all;

    public function __construct(string $file)
    {
        /** @var list<Template> $list */
        $list = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        $this->all = array_column($list, null, 'key');
    }

    /** @return Template */
    public function get(string $key): array
    {
        return $this->all[$key] ?? throw new InvalidArgumentException("There is no text {$key}.");
    }

    /** @param  array<string, string>  $values */
    public function letter(string $key, array $values, string $phone, ?string $email = null): Letter
    {
        $text = $this->get($key)['text'];
        preg_match_all('/\{(\w+)\}/', $text, $blanks);
        $ordered = [];

        foreach ($blanks[1] as $blank) {
            // One line only: a new line could look like a second message.
            $ordered[$blank] = trim((string) preg_replace('/\s+/', ' ', $values[$blank] ?? throw new InvalidArgumentException("The text {$key} needs {$blank}.")));
        }

        return new Letter($key, $ordered, strtr($text, array_combine(array_map(fn (string $b): string => "{{$b}}", array_keys($ordered)), $ordered)), $phone, $email, $ordered['centre'] ?? 'Black and White Medicals');
    }
}
