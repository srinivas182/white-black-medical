<?php

declare(strict_types=1);

namespace App\LabTrial;

use App\Lab\ValueReader;
use App\Patients\Patient;
use Illuminate\Support\Carbon;

/**
 * Puts two results of one test beside each other. It converts no unit and allows nothing that the laboratory did not write down.
 *
 * @phpstan-import-type Part from ValueReader
 *
 * @phpstan-type Their array{key: string, value: string, unit: string}
 * @phpstan-type Limit array{kind: string, amount: string}
 */
final readonly class Compare
{
    /** The worse one counts for the whole test. */
    private const array WORSE = ['same' => 0, 'round' => 1, 'within' => 2, 'differs' => 3, 'unit' => 3, 'missing' => 3];

    public function __construct(private ValueReader $reader) {}

    /**
     * @param  list<Part>  $parts
     * @param  list<array{key: string, kind: string, value: string, unit: string, flag: string, ...}>  $ours
     * @param  list<Their>  $theirs
     * @param  array<string, Limit>  $limits  By the key of the value
     * @return array{state: string, care: bool, offs: array<string, string>}
     */
    public function of(array $parts, array $ours, array $theirs, array $limits, Patient $patient, Carbon $on): array
    {
        $their = array_column($theirs, null, 'key');
        $kinds = array_column($parts, null, 'key');
        $offs = [];
        $care = false;

        foreach ($ours as $o) {
            $t = $their[$o['key']] ?? null;
            $off = match (true) {
                $t === null => 'missing',
                $t['unit'] !== '' && self::unit($t['unit']) !== self::unit($o['unit']) => 'unit',
                $o['kind'] === 'number' => self::numbers($o['value'], $t['value'], $limits[$o['key']] ?? null),
                default => self::plain($o['value']) === self::plain($t['value']) ? 'same' : 'differs',
            };
            $offs[$o['key']] = $off;

            if ($off === 'same') {
                continue;
            }

            // Words that differ, another unit, or a value that is not there: a person has to look.
            if ($o['kind'] !== 'number' || in_array($off, ['unit', 'missing'], true)) {
                $care = true;

                continue;
            }

            $range = isset($kinds[$o['key']]) ? $this->reader->range($kinds[$o['key']], $patient, $on) : null;
            $number = ValueReader::number($t['value'] ?? '');
            // Without a range nobody can say that it does not matter.
            $care = $care || ($range === null || $number === null ? $off === 'differs' : ValueReader::flag($number, $range) !== $o['flag']);
        }

        $state = array_reduce($offs, fn (string $worst, string $o): string => self::WORSE[$o] > self::WORSE[$worst] ? (self::WORSE[$o] === 3 ? 'differs' : $o) : $worst, 'same');

        return ['state' => $state, 'care' => $care, 'offs' => $offs];
    }

    /**
     * Whole numbers of a ten-thousandth, so that 0.1 and 0.2 are exactly that.
     *
     * @param  ?Limit  $limit
     */
    public static function numbers(string $ours, string $theirs, ?array $limit): string
    {
        [$a, $b] = [self::parse($ours), self::parse($theirs)];

        // "<0.1" and "0.1" are not the same thing, however close they look.
        if ($a === null || $b === null || $a['sign'] !== $b['sign']) {
            return 'differs';
        }

        $off = abs($a['at'] - $b['at']);
        $amount = $limit === null || $limit['amount'] === '' ? null : (self::parse($limit['amount'])['at'] ?? null);

        return match (true) {
            $off === 0 => 'same',
            // One of the two shows fewer digits.
            $a['digits'] !== $b['digits'] && 2 * $off <= 10 ** (4 - min($a['digits'], $b['digits'])) => 'round',
            $limit === null || $amount === null => 'differs',
            $limit['kind'] === 'plain' => $off <= $amount ? 'within' : 'differs',
            // Of what the other system says.
            $limit['kind'] === 'share' => $off * 1_000_000 <= $amount * abs($b['at']) ? 'within' : 'differs',
            default => 'differs',
        };
    }

    public static function unit(string $said): string
    {
        return str_replace([' ', "\u{00B5}", "\u{03BC}", "\u{00B2}", "\u{00B3}", '^'], ['', 'u', 'u', '2', '3', ''], mb_strtolower(trim($said)));
    }

    public static function plain(string $said): string
    {
        return mb_strtolower(str($said)->squish()->toString());
    }

    /** @return ?array{sign: string, at: int, digits: int} */
    private static function parse(string $said): ?array
    {
        $clean = str_replace([',', ' '], ['.', ''], $said);

        if (ValueReader::number($clean) === null || preg_match('/^([<>]?)(-?)(\d+)(?:\.(\d+))?$/', $clean, $f) !== 1) {
            return null;
        }

        $digits = $f[4] ?? '';
        $at = (int) ($f[3].str_pad($digits, 4, '0'));

        return ['sign' => $f[1], 'at' => $f[2] === '-' ? -$at : $at, 'digits' => strlen($digits)];
    }
}
