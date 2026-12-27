<?php

declare(strict_types=1);

namespace App\Claims;

use App\Activity\ActivityLog;
use App\Centres\StaffMember;
use App\Moving\ListReader;
use App\Refusal;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

/**
 * The list of codes that a centre has loaded. We deliver none, and we never give the list of one centre to another one.
 * Each line in the packed file: code, words, U when it can be used on its own, F when it can stand first.
 */
final class CodeBook
{
    private ?string $text = null;

    private ?string $low = null;

    public function __construct(private readonly ClaimRules $rules, private readonly ListReader $reader, private readonly ActivityLog $log) {}

    public function now(): ?CodeList
    {
        return CodeList::query()->where('state', 'on')->latest()->first();
    }

    /** Reads a file. It counts only after somebody has looked at it. */
    public function load(string $file, string $title, string $source, StaffMember $me): CodeList
    {
        $at = null;
        $out = [];
        $this->reader->each($file, function (array $cells) use (&$at, &$out): void {
            if ($at === null) {
                $at = $this->places($cells);

                return;
            }

            $code = strtoupper(trim($cells[$at['code']] ?? ''));

            if (preg_match($this->rules->codeForm, $code) !== 1 || isset($out[$code])) {
                return;
            }

            count($out) >= $this->rules->listMostRows && throw new Refusal("This list has more than {$this->rules->listMostRows} codes.");
            $yes = fn (string $what): bool => ! isset($at[$what]) || ! in_array(strtolower(trim($cells[$at[$what]] ?? '')), ['n', 'no', '0', 'false'], true);
            $out[$code] = $code."\t".trim((string) preg_replace('/\s+/u', ' ', $cells[$at['words']] ?? ''))."\t".($yes('use') ? 'U' : '').($yes('first') ? 'F' : '')."\t".$this->limits($cells, $at);
        });
        $out === [] && throw new Refusal('We find no codes in this file. The first line has to be the names of the columns.');
        ksort($out);
        $id = (string) str()->uuid();
        $path = "claims/{$me->centre_id}/{$id}.gz";
        $this->disk()->put($path, (string) gzencode("\n".implode("\n", $out)."\n", 9)) || throw new Refusal('The list could not be saved. Try again.');
        $list = new CodeList(['title' => $title, 'source' => $source, 'path' => $path, 'rows' => count($out), 'columns' => array_keys($at ?? []), 'sample' => array_map($this->line(...), array_slice(array_values($out), 0, 5)), 'state' => 'look', 'loaded_by' => $me->id]);
        $list->id = $id;
        $list->save();

        return $list;
    }

    public function use(string $id, StaffMember $me): void
    {
        $list = CodeList::query()->where('state', '<>', 'on')->findOrFail($id);
        CodeList::query()->where('state', 'on')->update(['state' => 'old']);
        $list->update(['state' => 'on']);
        [$this->text, $this->low] = [null, null];
        $this->log->centre($me, 'claim.list', ['title' => $list->title, 'count' => (string) $list->rows]);
    }

    /**
     * By the start of the code, or by words that all have to stand in the line.
     *
     * @return list<array{code: string, words: string}>
     */
    public function find(string $typed): array
    {
        $typed = trim(str_replace(["\t", "\n", "\r"], ' ', $typed));

        if (mb_strlen($typed) < 2) {
            return [];
        }

        $words = array_values(array_filter(explode(' ', $typed)));
        $found = [];
        preg_match_all('/^'.preg_quote(strtoupper($typed), '/').'[^\n]*$/m', $this->text(), $hits);

        foreach (array_slice($hits[0], 0, 40) as $line) {
            $found[] = $line;
        }

        // The longest word first: it leaves the fewest lines to look at.
        usort($words, fn (string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));
        preg_match_all('/^[^\n]*'.preg_quote($words[0], '/').'[^\n]*$/miu', $this->text(), $hits);

        foreach ($hits[0] as $line) {
            count($found) < 40 && array_filter($words, fn (string $w): bool => mb_stripos($line, $w) === false) === [] && $found[] = $line;
        }

        // What cannot be used on its own is not offered.
        $good = array_filter(array_unique($found), fn (string $l): bool => str_contains(explode("\t", $l)[2] ?? '', 'U'));

        return array_slice(array_map($this->line(...), array_values($good)), 0, 20);
    }

    /**
     * Lines in which a word begins like this. Too many: the word says nothing, so none.
     *
     * @return array<string, array{code: string, words: string, use: bool, first: bool, sex: string, from: ?int, to: ?int, start: string, end: string}> By code
     */
    public function withWord(string $root, int $most): array
    {
        $text = $this->text();
        $low = $this->low ??= mb_strtolower($text);
        // The same length in bytes, so a place in one is the same place in the other. Else a word with special letters could cut a line.
        $text = strlen($low) === strlen($text) ? $text : $low;
        [$found, $at] = [[], 0];

        while (($at = strpos($low, $root, $at)) !== false) {
            $before = $at === 0 ? "\n" : $low[$at - 1];

            // In the middle of a word. A byte above 127 belongs to a special letter.
            if (ctype_alnum($before) || ord($before) > 127) {
                $at += strlen($root);

                continue;
            }

            $from = (int) strrpos($low, "\n", $at - strlen($low)) + 1;
            $end = (int) strpos($low, "\n", $at);
            $line = $this->full(substr($text, $from, $end - $from));
            $found[$line['code']] = $line;

            if (count($found) > $most) {
                return [];
            }

            $at = $end;
        }

        return $found;
    }

    /**
     * @param  list<string>  $codes
     * @return ?array<string, array{code: string, words: string, use: bool, first: bool, sex: string, from: ?int, to: ?int, start: string, end: string}> Null: no list is loaded
     */
    public function look(array $codes): ?array
    {
        if ($this->text() === '') {
            return null;
        }

        $found = [];

        foreach (array_unique($codes) as $code) {
            $from = strpos($this->text(), "\n{$code}\t");

            if ($from !== false) {
                $found[$code] = $this->full(substr($this->text(), $from + 1, (int) strpos($this->text(), "\n", $from + 1) - $from - 1));
            }
        }

        return $found;
    }

    /** Of the list that counts now, read once for each request. */
    private function text(): string
    {
        return $this->text ??= ($list = $this->now()) === null ? '' : (string) gzdecode((string) $this->disk()->get($list->path));
    }

    /** @return array{code: string, words: string, use: bool, first: bool, sex: string, from: ?int, to: ?int, start: string, end: string} */
    private function full(string $line): array
    {
        $cells = explode("\t", $line);
        $marks = strtoupper($cells[2] ?? '');
        // Lists from before have no fourth cell: then nothing is known about sex, age and day.
        [$sex, $from, $to, $start, $end] = [...explode('|', $cells[3] ?? ''), '', '', '', '', ''];

        return ['code' => strtoupper($cells[0]), 'words' => $cells[1] ?? '', 'use' => str_contains($marks, 'U'), 'first' => str_contains($marks, 'F'), 'sex' => strtoupper($sex), 'from' => $from === '' ? null : (int) $from, 'to' => $to === '' ? null : (int) $to, 'start' => $start, 'end' => $end];
    }

    /**
     * For whom and when a code counts, only from columns that we understand for sure: M or F, whole years, and days as YYYYMMDD or YYYY-MM-DD.
     *
     * @param  array<int, string>  $cells
     * @param  array<string, int>  $at
     */
    private function limits(array $cells, array $at): string
    {
        $cell = fn (string $what): string => isset($at[$what]) ? strtoupper(trim($cells[$at[$what]] ?? '')) : '';
        $sex = in_array($cell('sex'), ['M', 'MALE'], true) ? 'M' : (in_array($cell('sex'), ['F', 'FEMALE'], true) ? 'F' : '');
        $years = fn (string $what): string => preg_match('/^\d{1,3}$/', $cell($what)) === 1 ? $cell($what) : '';
        $day = fn (string $what): string => preg_match('/^(\d{4})-?(\d{2})-?(\d{2})$/', $cell($what), $d) === 1 && checkdate((int) $d[2], (int) $d[3], (int) $d[1]) ? "{$d[1]}-{$d[2]}-{$d[3]}" : '';
        $all = [$sex, $years('from'), $years('to'), $day('start'), $day('end')];

        return implode('', $all) === '' ? '' : implode('|', $all);
    }

    /** @return array{code: string, words: string} */
    private function line(string $line): array
    {
        $cells = explode("\t", $line);

        return ['code' => $cells[0], 'words' => $cells[1] ?? ''];
    }

    /**
     * @param  list<string>  $names
     * @return array<string, int>
     */
    private function places(array $names): array
    {
        $plain = array_map(fn (string $n): string => (string) preg_replace('/[^a-z0-9]/', '', strtolower($n)), $names);
        $at = [];

        foreach ($this->rules->columns() as $what => $known) {
            foreach ($known as $name) {
                $place = array_search($name, $plain, true);

                if ($place !== false && ! in_array($place, $at, true)) {
                    $at[$what] = (int) $place;

                    break;
                }
            }
        }

        isset($at['code'], $at['words']) || throw new Refusal('Name the column with the code "Code" and the column with its meaning "Description". Then load the file again.');

        return $at;
    }

    private function disk(): Filesystem
    {
        return Storage::disk(config()->string('platform.papers_disk'));
    }
}
