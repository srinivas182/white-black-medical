<?php

declare(strict_types=1);

namespace App\Connections\Services;

use App\Connections\DraftedNote;
use App\Connections\NoteService;
use App\Connections\SendFailed;

/**
 * No AI: for test systems. For sound it always gives the same invented visit, whatever was said.
 * The draft has mistakes on purpose, the ones that real services make, so that people learn to look.
 */
final class TestNotes implements NoteService
{
    private const array VISIT = [
        ['care', 'What can I do for you today?'],
        ['patient', 'I have had a cough for five days, and it is worse at night.'],
        ['care', 'Do you have a fever?'],
        ['patient', 'No fever, but I am very tired.'],
        ['patient', 'I get a rash from Testacillin.'],
        ['care', 'I listen to your chest. It is clear on both sides.'],
        ['patient', 'My neighbour says it is the flu.'],
        ['care', 'I think this is a common cold.'],
        ['care', 'Take Demozol syrup, 5 ml at night.'],
        ['care', 'Actually no, leave that. Drink a lot and rest.'],
        ['care', 'Come back in 7 days if it is not better, or at once if you cannot breathe well.'],
    ];

    private const array DRAFT = [
        ['reason', 'Cough for 5 days', [1]],
        ['story', 'The cough is worse at night. Very tired.', [1, 3]],
        ['story', 'Has a fever.', [3]],
        ['found', 'Chest clear on both sides.', [5]],
        ['found', 'Temperature 38.2.', []],
        ['think', 'Flu.', [6]],
        ['think', 'Common cold.', [7]],
        ['plan', 'Demozol syrup, 5 ml at night.', [8]],
        ['plan', 'Drink a lot and rest. Come back in 7 days if it is not better.', [9, 10]],
        ['advice', 'Drink a lot and rest. Come back at once if you cannot breathe well.', [9, 10]],
    ];

    /** Somebody speaks about a picture. The draft swallows a "no", invents a line, and overhears that a word was taken back. */
    private const array PICTURE = [
        ['care', 'There is no break in the bone.'],
        ['care', 'The space in the joint is as wide as usual.'],
        ['care', 'There is fluid in the joint, about 5 mm.'],
        ['care', 'The skin around it is thin.'],
        ['care', 'Actually, leave that about the skin.'],
        ['care', 'In conclusion, fluid in the joint after a fall, and nothing is broken.'],
    ];

    private const array PICTURE_DRAFT = [
        ['found', 'There is a break in the bone.', [0]],
        ['found', 'The space in the joint is as wide as usual.', [1]],
        ['found', 'Fluid in the joint, about 5 mm.', [2]],
        ['found', 'The skin around it is thin.', [3]],
        ['found', 'A screw of 12 mm is seen.', []],
        ['think', 'Fluid in the joint after a fall. Nothing is broken.', [5]],
    ];

    private const array WORDS = [
        'advice' => ['drink', 'rest', 'come back', 'at home', 'avoid'], 'plan' => ['give', 'gave', 'take', 'tablet', 'syrup', 'refer', 'blood test', 'x-ray', 'come again', 'sick note', 'start', 'stop'],
        'think' => ['i think', 'probably', 'looks like', 'most likely', 'rule out'], 'found' => ['chest', 'throat', 'temperature', 'pressure', 'swollen', 'clear', 'pulse', 'looks', 'belly', 'skin'],
    ];

    public function draft(array $keys, ?string $sound, ?string $words, array $prompts): DraftedNote
    {
        $keys['word'] === 'wrong' && throw new SendFailed('The service does not accept the keys. Check them.');

        $picture = array_keys($prompts) === ['found', 'think'];
        [$visit, $draft] = $picture ? [self::PICTURE, self::PICTURE_DRAFT] : [self::VISIT, self::DRAFT];

        if ($words === null) {
            return new DraftedNote(
                array_map(fn (array $s): array => ['who' => $s[0], 'text' => $s[1]], $visit),
                array_values(array_map(fn (array $l): array => ['part' => $l[0], 'text' => $l[1], 'from' => $l[2]], $draft)),
            );
        }

        $said = array_values(array_filter(array_map(trim(...), preg_split('/(?<=[.!?])\s+|\R+/u', $words) ?: []), fn (string $s): bool => $s !== ''));

        return new DraftedNote(array_map(fn (string $s): array => ['who' => 'care', 'text' => $s], $said), array_map(fn (string $s, int $i): array => ['part' => $picture ? (preg_match('/conclusion|in short|i think/i', $s) === 1 ? 'think' : 'found') : $this->part($s, $i), 'text' => mb_ucfirst($s), 'from' => [$i]], $said, array_keys($said)));
    }

    public function test(array $keys): void
    {
        $keys['word'] === 'wrong' && throw new SendFailed('The service does not accept the keys. Check them.');
    }

    private function part(string $sentence, int $at): string
    {
        foreach (self::WORDS as $part => $words) {
            foreach ($words as $word) {
                if (str_contains(mb_strtolower($sentence), $word)) {
                    return $part;
                }
            }
        }

        return $at === 0 ? 'reason' : 'story';
    }
}
