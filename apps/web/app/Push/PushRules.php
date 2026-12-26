<?php

declare(strict_types=1);

namespace App\Push;

/**
 * Which message may stand on a locked phone, and with which fixed words. From packages/domain/push.json.
 *
 * @phpstan-type Group array{app: string, title: string, about: string, words: string, always?: bool}
 * @phpstan-type Text array{group: string, open: string, also?: bool}
 */
final readonly class PushRules
{
    public string $title;

    /** @var array<string, Group> */
    public array $groups;

    /** @var array<string, Text> */
    public array $texts;

    public int $receiptMinutes;

    public int $keepDays;

    public function __construct(string $file)
    {
        /** @var array{title: string, groups: array<string, Group>, texts: array<string, Text>, receiptMinutes: int, keepDays: int} $data */
        $data = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        $this->title = $data['title'];
        $this->groups = $data['groups'];
        $this->texts = $data['texts'];
        $this->receiptMinutes = $data['receiptMinutes'];
        $this->keepDays = $data['keepDays'];
    }

    /** @return list<array{key: string, title: string, about: string, always: bool}> */
    public function of(string $app): array
    {
        $found = array_filter($this->groups, fn (array $g): bool => $g['app'] === $app);

        return array_map(fn (string $key, array $g): array => ['key' => $key, 'title' => $g['title'], 'about' => $g['about'], 'always' => $g['always'] ?? false], array_keys($found), array_values($found));
    }

    /** Urgent ones go by SMS or WhatsApp too: nobody knows if somebody has seen a notification. */
    public function also(string $template): bool
    {
        return $this->texts[$template]['also'] ?? false;
    }
}
