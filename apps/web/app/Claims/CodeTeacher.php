<?php

declare(strict_types=1);

namespace App\Claims;

use App\Activity\ActivityLog;
use App\Centres\StaffMember;
use App\Refusal;

/** Writes down what was chosen and what came back, and keeps the examples of the doctors. */
final readonly class CodeTeacher
{
    public function __construct(private CodeHints $hints, private CodeWords $words, private CodeBook $book, private ActivityLog $log) {}

    /**
     * How it stood before the doctor confirms. Asked again, because the page can be old.
     *
     * @return array{codes: list<string>, kind: string}
     */
    public function before(Claim $claim): array
    {
        $codes = array_column($claim->codes ?? [], 'code');

        return ['codes' => $codes, 'kind' => match (true) {
            $claim->question !== null => 'asked', $claim->back_until !== null && $claim->confirmed_at !== null => 'back', $codes !== [] => 'self', default => 'first'
        }];
    }

    /**
     * @param  array{codes: list<string>, kind: string}  $before
     * @param  list<array{code: string, words: string}>  $codes
     * @param  array<string, string>  $refused  Reason by code
     */
    public function chosen(Claim $claim, array $before, array $codes, array $refused, ?string $why, StaffMember $me): void
    {
        $now = array_column($codes, 'code');

        if ($now === $before['codes'] && $before['kind'] !== 'first') {
            return;
        }

        $shown = $this->hints->for($claim, $me);
        $offered = array_values(array_unique([
            ...array_merge(...array_map(fn (array $g): array => array_column($g['options'], 'code'), $shown['groups'])),
            ...array_merge(...array_map(fn (array $m): array => array_column($m['codes'], 'code'), [...$shown['mine'], ...$shown['examples']])),
        ]));
        $refused = array_intersect_key($refused, array_flip(array_diff($offered, $now)));
        $note = CodeHints::note($claim, ClaimCheck::patients(collect([$claim]))[$claim->patient_id], $me);
        // The words of a closed note stay in the note.
        $words = $note === null || $note->closed ? [] : array_map(strval(...), array_keys(array_filter($this->words->read((string) ($note->body['think'] ?? '')), fn (array $w): bool => ! $w['no'])));
        $taken = count(array_intersect($now, $offered));
        CodeChoice::create([
            'claim_id' => $claim->id, 'person_id' => $me->id, 'kind' => $before['kind'], 'about' => ['words' => $words, 'taken' => $codes, 'offered' => $offered, 'refused' => array_keys($refused)],
            'offered' => count($offered), 'taken' => $taken, 'own' => count($now) - $taken, 'refused' => (object) array_count_values($refused), 'why' => $before['kind'] === 'first' ? null : $why,
        ]);
    }

    /** Somebody says that it was about the code. */
    public function returned(Claim $claim, string $source, StaffMember $me): void
    {
        $person = $claim->confirmed_by ?? $claim->person_id;
        $person === null || CodeReturn::create(['claim_id' => $claim->id, 'person_id' => $person, 'source' => $source, 'made_by' => $me->id]);
    }

    /** @param  list<string>  $codes */
    public function teach(string $words, array $codes, string $why, StaffMember $me): CodeExample
    {
        CodeExample::query()->whereNull('stopped_at')->count() >= $this->words->number('examplesMost') && throw new Refusal("At most {$this->words->number('examplesMost')} examples. Take one out first.");
        array_filter($this->words->read($words), fn (array $w): bool => ! $w['no']) === [] && throw new Refusal('Write the words that could stand in a note, for example what it is and where.');
        $list = $this->book->look($codes) ?? throw new Refusal('First load a list of codes, in the settings of claims.');

        foreach ($codes as $code) {
            ($list[$code]['use'] ?? false) || throw new Refusal("{$code} is not in your list, or it cannot be used on its own.");
        }

        $example = CodeExample::create(['words' => $words, 'codes' => array_map(fn (string $c): array => ['code' => $c, 'words' => $list[$c]['words']], $codes), 'why' => $why, 'made_by' => $me->id]);
        $this->log->centre($me, 'code.example', []);

        return $example;
    }

    public function stop(string $id, StaffMember $me): void
    {
        CodeExample::query()->whereNull('stopped_at')->findOrFail($id)->update(['stopped_at' => now(), 'stopped_by' => $me->id]);
        $this->log->centre($me, 'code.example_off', []);
    }
}
