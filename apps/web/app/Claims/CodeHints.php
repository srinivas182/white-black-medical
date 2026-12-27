<?php

declare(strict_types=1);

namespace App\Claims;

use App\Care\CareBook;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Notes\Note;
use App\Patients\Patient;
use App\Updates\Updates;
use Illuminate\Support\Carbon;

/**
 * Compares the signed note with the list of the centre, and shows which codes have the same words. The doctor decides.
 * It never looks at a price, and nothing is ever chosen here.
 */
final readonly class CodeHints
{
    public const string UPDATE = 'code-hints';

    public function __construct(private CodeWords $words, private CodeBook $book, private Updates $updates) {}

    public function on(Centre $centre): bool
    {
        return $this->updates->has(self::UPDATE, $centre) && $this->updates->has(ClaimDesk::UPDATE, $centre);
    }

    /** What the person who treated signed about that day. Nobody else reads it here. */
    public static function note(Claim $claim, Patient $patient, StaffMember $me): ?Note
    {
        return Note::query()->whereIn('patient_id', [$claim->patient_id, ...CareBook::files($patient)])->where('about_day', $claim->day)->where('written_by', $me->id)->whereNotIn('id', Note::query()->whereNotNull('corrects_id')->select('corrects_id'))->latest()->latest('id')->first();
    }

    /** @return array{note: bool, list: bool, unsure: bool, groups: list<array<string, mixed>>, mine: list<array<string, mixed>>, examples: list<array<string, mixed>>, left: array<string, int>} */
    public function for(Claim $claim, StaffMember $me): array
    {
        $patient = ClaimCheck::patients(collect([$claim]))[$claim->patient_id];
        $note = self::note($claim, $patient, $me);
        $think = (string) ($note->body['think'] ?? '');
        $empty = ['note' => $think !== '', 'list' => $this->book->now() !== null, 'unsure' => false, 'groups' => [], 'mine' => [], 'examples' => [], 'left' => []];

        if ($think === '') {
            return $empty;
        }

        $said = $this->words->read($think);
        $age = (int) Carbon::parse($patient->birth_date)->diffInYears(Carbon::parse($claim->day));
        $who = ['sex' => $patient->sex, 'age' => $age, 'day' => $claim->day];
        $found = $empty['list'] ? $this->match($said, $patient->sex, $age, $claim->day) : ['groups' => [], 'left' => []];

        return [...$empty, ...$found, 'unsure' => $this->words->isUnsure($think), 'mine' => $this->mine($said, $claim, $me, $who), 'examples' => $this->examples($said, $who)];
    }

    /**
     * @param  array<string, array{said: string, no: bool}>  $said
     * @return array{groups: list<array{because: list<string>, open: bool, options: list<array{code: string, words: string, adds: list<string>, first: bool}>}>, left: array<string, int>}
     */
    public function match(array $said, string $sex, int $age, string $day): array
    {
        $there = array_slice(array_filter($said, fn (array $w): bool => ! $w['no']), 0, $this->words->number('mostWords'), true);
        [$lines, $weight, $all] = [[], [], max(1, $this->book->now()->rows ?? 1)];

        foreach (array_keys($there) as $root) {
            $hits = $this->book->withWord((string) $root, $this->words->number('mostLines'));

            // A word that stands everywhere says nothing.
            if ($hits !== []) {
                $weight[$root] = log(1 + $all / count($hits));
                $lines += $hits;
            }
        }

        [$rows, $left] = [[], []];

        foreach ($lines as $line) {
            $row = $this->score($line, $said, $weight);

            if ($row === null) {
                continue;
            }

            $no = self::unfit($line, $sex, $age, $day);
            $no === null ? $rows[] = $row : $left[$no] = ($left[$no] ?? 0) + 1;
        }

        // Only by how well the words fit, then by the code itself. Never by what it pays.
        usort($rows, fn (array $a, array $b): int => $b['score'] <=> $a['score'] ?: strcmp($a['code'], $b['code']));
        $rows = array_filter($rows, fn (array $r): bool => $r['score'] >= $rows[0]['score'] * $this->words->number('keepFrom') / 100);
        $groups = [];

        foreach ($rows as $r) {
            $key = explode('.', $r['code'])[0].'|'.implode(' ', $r['because']);

            if (isset($groups[$key]) ? count($groups[$key]) < $this->words->number('mostOptions') : count($groups) < $this->words->number('mostGroups')) {
                $groups[$key][] = $r;
            }
        }

        return ['groups' => array_values(array_map(fn (array $g): array => [
            'because' => $g[0]['because'], 'open' => count($g) > 1 && $g[1]['score'] >= $g[0]['score'] * $this->words->number('sameFrom') / 100,
            'options' => array_map(fn (array $r): array => ['code' => $r['code'], 'words' => $r['words'], 'adds' => $r['adds'], 'first' => $r['first']], $g),
        ], $groups)), 'left' => $left];
    }

    /**
     * Why a code cannot be used for this person, and only when the list says so.
     *
     * @param  array{code: string, words: string, use: bool, first: bool, sex: string, from: ?int, to: ?int, start: string, end: string}  $line
     */
    public static function unfit(array $line, string $sex, int $age, string $day): ?string
    {
        return match (true) {
            ! $line['use'] => 'use',
            ($line['sex'] === 'M' && $sex === 'female') || ($line['sex'] === 'F' && $sex === 'male') => 'sex',
            ($line['from'] !== null && $age < $line['from']) || ($line['to'] !== null && $age > $line['to']) => 'age',
            ($line['start'] !== '' && $day < $line['start']) || ($line['end'] !== '' && $day > $line['end']) => 'day',
            default => null,
        };
    }

    /**
     * @param  array{code: string, words: string, use: bool, first: bool, sex: string, from: ?int, to: ?int, start: string, end: string}  $line
     * @param  array<string, array{said: string, no: bool}>  $said
     * @param  array<string, float>  $weight
     * @return ?array{code: string, words: string, first: bool, score: float, because: list<string>, adds: list<string>}
     */
    private function score(array $line, array $said, array $weight): ?array
    {
        [$sum, $because, $adds, $many] = [0.0, [], [], 0];

        foreach ($this->words->read($line['words']) as $root => $w) {
            $many++;
            $hit = $this->find((string) $root, $said);

            if ($hit === null) {
                $w['no'] || $adds[] = $w['said'];

                continue;
            }

            // The note says no fever, and the code says fever. Or the other way round.
            if ($said[$hit]['no'] !== $w['no']) {
                return null;
            }

            $sum += $weight[$hit] ?? 0.0;
            $w['no'] || $because[] = $said[$hit]['said'];
        }

        return $because === [] ? null : ['code' => $line['code'], 'words' => $line['words'], 'first' => $line['first'], 'score' => $sum * (0.4 + 0.6 * count($because) / max(1, $many)), 'because' => $because, 'adds' => array_slice($adds, 0, 6)];
    }

    /** @param  array<string, mixed>  $among */
    private function find(string $root, array $among): ?string
    {
        if (isset($among[$root])) {
            return $root;
        }

        foreach ($among as $other => $_) {
            if (CodeWords::same($root, (string) $other)) {
                return (string) $other;
            }
        }

        return null;
    }

    /**
     * What this doctor chose for nearly the same words before.
     *
     * @param  array<string, array{said: string, no: bool}>  $said
     * @param  array{sex: string, age: int, day: string}  $who
     * @return list<array{codes: list<array{code: string, words: string}>, times: int}>
     */
    private function mine(array $said, Claim $claim, StaffMember $me, array $who): array
    {
        $now = array_map(strval(...), array_keys(array_filter($said, fn (array $w): bool => ! $w['no'])));
        $latest = CodeChoice::query()->where('person_id', $me->id)->where('claim_id', '<>', $claim->id)->latest('id')->limit($this->words->number('pastMost'))->get()->unique('claim_id');
        $found = [];

        foreach ($latest as $c) {
            $before = $c->about['words'];
            $both = count(array_filter($now, fn (string $w): bool => $this->find($w, array_fill_keys($before, true)) !== null));

            if ($before === [] || $now === [] || $both * 100 < $this->words->number('pastFrom') * max(count($before), count($now))) {
                continue;
            }

            $key = implode(' ', array_column($c->about['taken'], 'code'));
            $found[$key] = ['codes' => $c->about['taken'], 'times' => ($found[$key]['times'] ?? 0) + 1];
        }

        usort($found, fn (array $a, array $b): int => $b['times'] <=> $a['times']);

        return array_slice(array_values(array_filter($found, fn (array $f): bool => $this->stillGood(array_column($f['codes'], 'code'), $who))), 0, 2);
    }

    /**
     * @param  array<string, array{said: string, no: bool}>  $said
     * @param  array{sex: string, age: int, day: string}  $who
     * @return list<array{id: string, words: string, codes: list<array{code: string, words: string}>, why: string, by: string}>
     */
    private function examples(array $said, array $who): array
    {
        $found = [];

        foreach (CodeExample::query()->whereNull('stopped_at')->latest()->limit($this->words->number('examplesMost'))->get() as $e) {
            [$hit, $all] = [0, 0];

            foreach ($this->words->read($e->words) as $root => $w) {
                $at = $this->find((string) $root, $said);

                if ($at !== null && $said[$at]['no'] !== $w['no']) {
                    continue 2;
                }

                $w['no'] || $all++;
                $w['no'] || $at === null || $hit++;
            }

            $all > 0 && $hit * 100 >= $this->words->number('exampleFrom') * $all && $this->stillGood(array_column($e->codes, 'code'), $who) && $found[] = ['fit' => $hit / $all, 'e' => $e];
        }

        usort($found, fn (array $a, array $b): int => $b['fit'] <=> $a['fit']);
        $names = StaffMember::query()->whereKey(array_map(fn (array $f): string => $f['e']->made_by, $found))->get()->keyBy('id');

        return array_map(fn (array $f): array => ['id' => $f['e']->id, 'words' => $f['e']->words, 'codes' => $f['e']->codes, 'why' => $f['e']->why, 'by' => (string) $names->get($f['e']->made_by)?->name], array_slice($found, 0, 2));
    }

    /**
     * A new list can have lost a code, and what fitted one patient need not fit the next.
     *
     * @param  list<string>  $codes
     * @param  array{sex: string, age: int, day: string}  $who
     */
    private function stillGood(array $codes, array $who): bool
    {
        $list = $this->book->look($codes);

        return $list === null || array_filter($codes, fn (string $c): bool => ! isset($list[$c]) || self::unfit($list[$c], $who['sex'], $who['age'], $who['day']) !== null) === [];
    }
}
