<?php

declare(strict_types=1);

namespace App\LabMachines;

/**
 * Takes a message of a machine apart: which tube, which code, which value. It knows no test and no patient, and it guesses nothing.
 * Only what is described in openly readable manuals of machines: see docs/sprints/sprint-17.md, part 5.
 *
 * @phpstan-type Told array{code: string, value: string, unit: string, flag: string, words: string}
 * @phpstan-type Tube array{sample: string, control: bool, values: list<Told>}
 */
final readonly class MachineTalk
{
    /**
     * @param  array<string, string>  $columns  Only a file: heading of each column
     * @return list<Tube> Empty: nothing in it that we can read
     */
    public static function read(string $said, string $sampleAt, array $columns): array
    {
        $said = mb_check_encoding($said, 'UTF-8') ? $said : mb_convert_encoding($said, 'UTF-8', 'ISO-8859-1');
        $said = (string) preg_replace('/^\x{FEFF}/u', '', $said);
        $lines = array_values(array_filter(preg_split('/\r\n|\r|\n/', $said) ?: [], fn (string $l): bool => trim($l) !== ''));

        return match (true) {
            $lines === [] => [],
            str_starts_with($lines[0], 'MSH') => self::hl7($lines, $sampleAt),
            preg_match('/^H[^A-Za-z0-9\s]/', $lines[0]) === 1 => self::astm($lines),
            default => self::table($lines, $columns),
        };
    }

    /**
     * @param  list<string>  $lines
     * @return list<Tube>
     */
    private static function astm(array $lines): array
    {
        $f = $r = $c = $e = '';
        /** @var list<Tube> $tubes */
        $tubes = [];

        foreach ($lines as $line) {
            // Each header says itself which signs divide the parts. A file can hold several messages.
            if ($line[0] === 'H') {
                [$f, $r, $c, $e] = [mb_substr($line, 1, 1), mb_substr($line, 2, 1), mb_substr($line, 3, 1), mb_substr($line, 4, 1)];

                if ($r === '' || $c === '' || $e === '') {
                    return [];
                }

                continue;
            }

            $parts = self::cut($f, $line);
            $at = fn (int $i): string => trim($parts[$i] ?? '');
            $plain = fn (string $s): string => trim(strtr($s, [$e.'F'.$e => $f, $e.'S'.$e => $c, $e.'R'.$e => $r, $e.'E'.$e => $e]));

            if ($parts[0] === 'O') {
                $tubes[] = ['sample' => $plain(self::cut($c, $at(2))[0]), 'control' => $at(11) === 'Q', 'values' => []];
            } elseif ($parts[0] === 'R') {
                $code = self::cut($c, $at(2));
                // The code of the machine stands in the fourth part. Some write it elsewhere: then the whole field is the code.
                $tubes = self::add($tubes, ['code' => $plain(($code[3] ?? '') !== '' ? $code[3] : trim($at(2), $c.' ')), 'value' => $plain(trim($at(3), $c)), 'unit' => $plain(self::cut($c, $at(4))[0]), 'flag' => $plain(self::signs($r, $at(6), $at(8))), 'words' => '']);
            } elseif ($parts[0] === 'C') {
                $tubes = self::note($tubes, str_replace($c, ' ', $plain($at(3))));
            }
        }

        return self::full($tubes);
    }

    /**
     * @param  list<string>  $lines
     * @return list<Tube>
     */
    private static function hl7(array $lines, string $sampleAt): array
    {
        $f = $c = $r = $e = $s = $spm = '';
        $control = $wantsTube = false;
        /** @var list<Tube> $tubes */
        $tubes = [];

        foreach ($lines as $line) {
            if (str_starts_with($line, 'MSH')) {
                [$f, $c, $r, $e, $s] = [mb_substr($line, 3, 1), mb_substr($line, 4, 1), mb_substr($line, 5, 1), mb_substr($line, 6, 1), mb_substr($line, 7, 1)];

                // Only messages with results. A question of the machine is no result.
                if ($c === '' || $c === $f || ! in_array(self::cut($c, self::cut($f, $line)[8] ?? '')[0], ['ORU', 'OUL'], true)) {
                    return [];
                }

                [$spm, $control] = ['', false];

                continue;
            }

            $parts = self::cut($f, $line);
            $at = fn (int $i): string => trim($parts[$i] ?? '');
            $plain = fn (string $t): string => trim($e === '' ? $t : strtr($t, [$e.'F'.$e => $f, $e.'S'.$e => $c, $e.'T'.$e => $s, $e.'R'.$e => $r, $e.'E'.$e => $e]));
            $first = fn (int $i): string => $plain(self::cut($s, self::cut($c, $at($i))[0])[0]);

            if ($parts[0] === 'SPM') {
                [$spm, $control] = [$first(2), $first(11) === 'Q'];
                $last = array_key_last($tubes);

                // It can stand before its order or behind it.
                if ($wantsTube && $last !== null) {
                    $tubes[$last] = ['sample' => $sampleAt === 'SPM-2' ? $spm : $tubes[$last]['sample'], 'control' => $control, 'values' => $tubes[$last]['values']];
                    $wantsTube = false;
                }
            } elseif ($parts[0] === 'OBR') {
                $tubes[] = ['sample' => match ($sampleAt) {
                    'OBR-2' => $first(2), 'OBR-3' => $first(3), default => $spm
                }, 'control' => $control, 'values' => []];
                $wantsTube = $spm === '';
            } elseif ($parts[0] === 'OBX' && in_array($at(2), ['NM', 'SN', 'ST', 'CE', 'CWE', 'IS', 'TX'], true)) {
                $value = match ($at(2)) {
                    'SN' => $plain(str_replace($c, '', $at(5))), 'CE', 'CWE' => $plain(self::cut($c, $at(5))[1] ?? $at(5)), default => $plain($at(5))
                };
                $tubes = self::add($tubes, ['code' => $first(3), 'value' => $value, 'unit' => $first(6), 'flag' => $plain(self::signs($r, $at(8), $at(11))), 'words' => '']);
            } elseif ($parts[0] === 'NTE') {
                $tubes = self::note($tubes, $plain($at(3)));
            }
        }

        return self::full($tubes);
    }

    /** @return non-empty-list<string> */
    private static function cut(string $by, string $text): array
    {
        return $by === '' ? [$text] : explode($by, $text);
    }

    /** The signs of the machine. A value that is not final gets one as well, so that somebody looks. */
    private static function signs(string $repeat, string $signs, string $status): string
    {
        return implode(' ', array_filter([...self::cut($repeat, $signs), in_array($status, ['', 'F'], true) ? '' : "status {$status}"], fn (string $s): bool => trim($s) !== ''));
    }

    /**
     * @param  list<Tube>  $tubes
     * @param  Told  $told
     * @return list<Tube>
     */
    private static function add(array $tubes, array $told): array
    {
        $last = array_key_last($tubes);
        // A value without a tube. It must not get lost, so it stands under a tube without a number.
        $tube = $last === null ? ['sample' => '', 'control' => false, 'values' => []] : $tubes[$last];
        $tube['values'][] = $told;

        return $last === null ? [$tube] : [...array_slice($tubes, 0, -1), $tube];
    }

    /**
     * @param  list<Tube>  $tubes
     * @return list<Tube>
     */
    private static function note(array $tubes, string $words): array
    {
        $last = array_key_last($tubes);
        $tube = $last === null ? null : $tubes[$last];
        $told = $tube === null ? null : ($tube['values'][count($tube['values']) - 1] ?? null);

        if ($tube === null || $told === null || $words === '') {
            return $tubes;
        }

        $told['words'] = mb_substr(trim("{$told['words']} {$words}"), 0, 300);
        $tube['values'] = [...array_slice($tube['values'], 0, -1), $told];

        return [...array_slice($tubes, 0, -1), $tube];
    }

    /**
     * @param  list<string>  $lines
     * @param  array<string, string>  $columns
     * @return list<Tube>
     */
    private static function table(array $lines, array $columns): array
    {
        $by = array_reduce([';', "\t", ','], fn (string $best, string $d): string => substr_count($lines[0], $d) > substr_count($lines[0], $best) ? $d : $best, ';');
        $cells = fn (string $line): array => array_map(fn (?string $s): string => trim((string) $s), str_getcsv($line, $by, '"', ''));
        $head = $cells($lines[0]);
        $where = [];

        foreach (['sample', 'code', 'value', 'unit', 'flag'] as $k) {
            $name = $columns[$k] ?? '';
            $at = $name === '' ? [] : array_keys($head, $name, true);
            // The same heading twice says nothing.
            $where[$k] = count($at) === 1 ? $at[0] : null;
        }

        if ($where['sample'] === null || $where['code'] === null || $where['value'] === null) {
            return [];
        }

        $tubes = [];

        foreach (array_slice($lines, 1) as $line) {
            $row = $cells($line);
            $get = fn (string $k): string => $where[$k] === null ? '' : ($row[$where[$k]] ?? '');
            $sample = $get('sample');
            $tubes["#{$sample}"] ??= ['sample' => $sample, 'control' => false, 'values' => []];
            $tubes["#{$sample}"]['values'][] = ['code' => $get('code'), 'value' => $get('value'), 'unit' => $get('unit'), 'flag' => $get('flag'), 'words' => ''];
        }

        return self::full(array_values($tubes));
    }

    /**
     * One entry for each tube, also when the machine wrote one order for each test.
     *
     * @param  list<Tube>  $tubes
     * @return list<Tube>
     */
    private static function full(array $tubes): array
    {
        $one = [];

        foreach ($tubes as $t) {
            if ($t['values'] === []) {
                continue;
            }

            $key = ($t['control'] ? 'q' : 'p').$t['sample'];
            $one[$key] = isset($one[$key]) ? [...$one[$key], 'values' => [...$one[$key]['values'], ...$t['values']]] : $t;
        }

        return array_values($one);
    }
}
