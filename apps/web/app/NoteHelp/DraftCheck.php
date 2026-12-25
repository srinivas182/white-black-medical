<?php

declare(strict_types=1);

namespace App\NoteHelp;

use App\Connections\DraftedNote;
use App\Notes\NoteRules;

/**
 * Looks at a draft before a person does. It trusts no service: each line has to stand on something that was said.
 * The words for "no" and "changed" are English. In other languages only the numbers and the sources are checked.
 *
 * @phpstan-type Line array{part: string, text: string, from: list<int>, flags: list<string>}
 * @phpstan-type Checked array{said: list<array{who: string, text: string}>, lines: list<Line>, left: list<array{at: int, why: string}>}
 */
final readonly class DraftCheck
{
    private const string NOT = "/\\b(no|not|never|none|without|denies|don't|doesn't|didn't|isn't|cannot|can't|hasn't|haven't)\\b/iu";

    private const string CHANGED = '/\\b(actually|instead|rather|leave that|not that|forget that|i mean|sorry, no)\\b/iu';

    /** Worth a look when no line of the draft uses it. */
    private const string IMPORTANT = '/\\d|\\b(allerg\\w*|rash|pain\\w*|hurt\\w*|bleed\\w*|blood|pregnan\\w*|breath\\w*|medicine\\w*|tablet\\w*|pill\\w*|chest|faint\\w*|fever|die|kill\\w*|suicid\\w*|safe|afraid|fell|swollen)\\b/iu';

    private const array NUMBERS = ['one' => '1', 'two' => '2', 'three' => '3', 'four' => '4', 'five' => '5', 'six' => '6', 'seven' => '7', 'eight' => '8', 'nine' => '9', 'ten' => '10', 'eleven' => '11', 'twelve' => '12'];

    /** How far after a sentence somebody can take it back. */
    private const int SOON = 2;

    public function __construct(private NoteRules $notes) {}

    /** @return Checked */
    public function look(DraftedNote $draft): array
    {
        $said = $draft->said;
        [$lines, $left, $used] = [[], [], []];

        foreach ($draft->lines as $line) {
            $from = array_values(array_filter($line['from'], fn (int $i): bool => isset($said[$i])));

            if (! isset($this->notes->titles[$line['part']]) || trim($line['text']) === '') {
                continue;
            }

            // What it is, only the person who gives care says. Not the patient, and never the computer.
            if ($line['part'] === 'think' && array_filter($from, fn (int $i): bool => $said[$i]['who'] === 'care') === []) {
                foreach ($from as $i) {
                    $left[$i] = 'opinion';
                }

                continue;
            }

            $used = [...$used, ...$from];
            $lines[] = ['part' => $line['part'], 'text' => mb_substr(trim($line['text']), 0, 1000), 'from' => $from, 'flags' => $this->flags($line['text'], $from, $said)];
        }

        foreach ($said as $i => $s) {
            if (! in_array($i, $used, true) && ! isset($left[$i]) && ! str_ends_with(trim($s['text']), '?') && preg_match(self::IMPORTANT, $this->digits($s['text'])) === 1) {
                $left[$i] = 'important';
            }
        }

        ksort($left);

        return ['said' => $said, 'lines' => $lines, 'left' => array_map(fn (int $at, string $why): array => ['at' => $at, 'why' => $why], array_keys($left), array_values($left))];
    }

    /**
     * @param  list<int>  $from
     * @param  list<array{who: string, text: string}>  $said
     * @return list<string>
     */
    private function flags(string $text, array $from, array $said): array
    {
        if ($from === []) {
            return ['new'];
        }

        $source = implode(' ', array_map(fn (int $i): string => $said[$i]['text'], $from));
        $flags = array_diff($this->numbers($text), $this->numbers($source)) === [] ? [] : ['number'];
        // One "no" in five sentences says little, so this looks only at lines that stand on one sentence.
        count($from) === 1 && preg_match(self::NOT, $text) !== preg_match(self::NOT, $source) && $flags[] = 'not';

        // Until the same person speaks again: "take this" - "all right" - "actually no".
        for ($i = max($from) + 1; $i <= max($from) + self::SOON && isset($said[$i]); $i++) {
            preg_match(self::CHANGED, $said[$i]['text']) === 1 && $flags[] = 'changed';

            if ($flags !== [] && end($flags) === 'changed' || $said[$i]['who'] === $said[max($from)]['who']) {
                break;
            }
        }

        return $flags;
    }

    /** @return list<string> */
    private function numbers(string $text): array
    {
        preg_match_all('/\\d+(?:[.,]\\d+)?/u', $this->digits($text), $found);

        return array_map(fn (string $n): string => str_replace(',', '.', $n), $found[0]);
    }

    private function digits(string $text): string
    {
        return (string) preg_replace_callback('/\\b('.implode('|', array_keys(self::NUMBERS)).')\\b/iu', fn (array $m): string => self::NUMBERS[mb_strtolower($m[1])], $text);
    }
}
