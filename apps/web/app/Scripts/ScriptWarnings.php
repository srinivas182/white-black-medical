<?php

declare(strict_types=1);

namespace App\Scripts;

use App\Connections\Catalogue;
use App\Connections\Connections;
use App\Connections\SendFailed;

/**
 * Warnings for the doctor. We only compare words. What medicines do to each other comes from a licensed service, when there is one.
 * Nothing here says what to give, or how much.
 *
 * @phpstan-type Warning array{id: string, kind: string, stops: bool, words: string, more: ?string, from: string}
 */
final readonly class ScriptWarnings
{
    private const string OURS = 'We compared the words';

    /** Words that stand on many boxes and mean nothing alone. */
    private const array COMMON = ['tablet', 'tablets', 'capsule', 'capsules', 'syrup', 'cream', 'ointment', 'drops', 'inhaler', 'injection', 'none', 'known', 'asked', 'allergy', 'allergic', 'forte', 'plus', 'with', 'daily', 'morning', 'evening', 'night', 'food', 'medicine', 'pain'];

    public function __construct(private Connections $connections, private Catalogue $catalogue) {}

    /**
     * @param  list<array{name: string, strength: string}>  $items
     * @return list<Warning>
     */
    public function look(array $items, string $allergies, string $takes): array
    {
        $found = [];
        [$allergic, $taking] = [self::words($allergies), self::words($takes)];

        foreach ($items as $i => $item) {
            $mine = self::words($item['name']);

            foreach (array_intersect($mine, $allergic) as $word) {
                $found[] = $this->warning('allergy', true, "Allergy: “{$word}” stands in the allergies too", null, self::OURS);
            }

            foreach (array_intersect($mine, $taking) as $word) {
                $found[] = $this->warning('double', true, "“{$word}” is taken already", null, self::OURS);
            }

            foreach (array_slice($items, 0, $i) as $other) {
                array_intersect($mine, self::words($other['name'])) !== [] && $found[] = $this->warning('double', true, "{$item['name']} stands here twice", null, self::OURS);
            }
        }

        return array_values(array_column([...$found, ...$this->asked($items, $allergies, $takes)], null, 'id'));
    }

    /** The service that checks, or null. */
    public function checker(): ?string
    {
        $service = $this->connections->proven('medicines');

        return $service === null ? null : $this->catalogue->offer('medicines', $service->service)['title'];
    }

    /**
     * @param  list<array{name: string, strength: string}>  $items
     * @return list<Warning>
     */
    private function asked(array $items, string $allergies, string $takes): array
    {
        $service = $this->connections->proven('medicines');

        if ($service === null) {
            return [];
        }

        try {
            $lines = $this->catalogue->checks($service->service)->check($service->keys, array_map(fn (array $i): string => trim("{$i['name']} {$i['strength']}"), $items), $this->parts($allergies), $this->parts($takes));

            return array_map(fn (array $l): array => $this->warning('clash', $l['stops'], $l['words'], $l['more'], $l['from']), $lines);
        } catch (SendFailed $failed) {
            // Loud, but not a wall: a patient cannot wait for a server.
            return [$this->warning('silent', true, 'The medicine check did not answer. Check it yourself.', $failed->getMessage(), 'Black and White Medicals')];
        }
    }

    /** @return Warning */
    private function warning(string $kind, bool $stops, string $words, ?string $more, string $from): array
    {
        return ['id' => substr(hash('sha256', "{$kind}|{$words}"), 0, 16), 'kind' => $kind, 'stops' => $stops, 'words' => $words, 'more' => $more, 'from' => $from];
    }

    /** @return list<string> Words that can mean a medicine */
    public static function words(string $text): array
    {
        $words = preg_split('/[^\p{L}]+/u', mb_strtolower($text), flags: PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_unique(array_diff(array_filter($words, fn (string $w): bool => mb_strlen($w) >= 4), self::COMMON)));
    }

    /** @return list<string> */
    private function parts(string $text): array
    {
        return array_values(array_filter(array_map(trim(...), preg_split('/[,;.\n]+/', $text) ?: []), fn (string $p): bool => $p !== ''));
    }
}
