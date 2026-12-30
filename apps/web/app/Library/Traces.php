<?php

declare(strict_types=1);

namespace App\Library;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Patients\Patient;

/** Looks for words that point to a person, a place or money, before anything leaves a centre. It finds a lot, not everything: people look too. */
final readonly class Traces
{
    /**
     * @param  list<string>  $texts
     * @return list<string> What was found, in words for the person who sends
     */
    public function in(array $texts, Centre $centre): array
    {
        $all = implode("\n", $texts);
        $found = [];
        preg_match('/\d(?:[ .\/-]?\d){5,}/u', $all, $n) === 1 && $found[] = "a long number: {$n[0]}";
        preg_match('/\S+@\S+/u', $all, $n) === 1 && $found[] = "an address for e-mail: {$n[0]}";
        preg_match('~(?:https?://|www\.)\S+~iu', $all, $n) === 1 && $found[] = "a page on the internet: {$n[0]}";
        preg_match('/(?:\bR|[$€£]|\bZAR|\brand)\s?\d[\d ,.]*/iu', $all, $n) === 1 && $found[] = 'money: '.trim($n[0]);
        $name = trim($centre->name);
        $name !== '' && $this->has($all, $name) && $found[] = "the name of your centre: {$name}";

        foreach (StaffMember::query()->get() as $m) {
            foreach (preg_split('/\s+/u', $m->name) ?: [] as $word) {
                if (mb_strlen($word) >= 3 && ! in_array(mb_strtolower($word), ['nurse', 'sister', 'doctor', 'prof'], true) && $this->has($all, $word, true)) {
                    $found[] = "a name from your team: {$word}";
                }
            }
        }

        // Only when two words with a capital stand side by side it can be the name of a patient.
        if (preg_match_all('/(?=(\p{Lu}\p{L}+\s+\p{Lu}\p{L}+))/u', $all, $pairs) > 0) {
            $pairs = array_flip(array_map(fn (string $p): string => mb_strtolower((string) preg_replace('/\s+/u', ' ', $p)), $pairs[1]));

            foreach (Patient::query()->withoutGlobalScope('real')->lazyById(500) as $p) {
                if (isset($pairs[mb_strtolower($p->name())])) {
                    $found[] = 'the name of a patient';

                    break;
                }
            }
        }

        return array_values(array_unique($found));
    }

    private function has(string $all, string $word, bool $capital = false): bool
    {
        return preg_match('/(?<!\p{L})'.preg_quote($word, '/').'(?!\p{L})/u'.($capital ? '' : 'i'), $all) === 1;
    }
}
