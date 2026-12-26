<?php

declare(strict_types=1);

namespace App\Lab;

use App\Patients\Patient;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Puts a typed value beside the range that the laboratory wrote down. It compares numbers and says nothing about an illness.
 *
 * @phpstan-type Range array{sex: string, from: int, to: ?int, low: string, high: string, callLow: string, callHigh: string}
 * @phpstan-type Part array{key: string, name: string, unit: string, kind: string, words: list<array{word: string, flag: string}>, ranges: list<Range>, least: string, most: string, jump?: string}
 * @phpstan-type Value array{key: string, name: string, unit: string, kind: string, value: string, low: string, high: string, flag: string}
 */
final readonly class ValueReader
{
    /**
     * @param  list<Part>  $parts
     * @param  array<string, mixed>  $typed  By the key of the part
     * @param  bool  $sure  Somebody has looked again at a value that is hardly possible
     * @return list<Value>
     */
    public function read(array $parts, array $typed, Patient $patient, Carbon $on, bool $sure): array
    {
        $values = $wrong = [];

        foreach ($parts as $p) {
            $said = str((string) ($typed[$p['key']] ?? ''))->squish()->toString();
            $range = $this->range($p, $patient, $on);
            $out = ['key' => $p['key'], 'name' => $p['name'], 'unit' => $p['unit'], 'kind' => $p['kind'], 'value' => $said, 'low' => $range['low'] ?? '', 'high' => $range['high'] ?? '', 'flag' => ''];

            if ($said === '') {
                $wrong["values.{$p['key']}"] = "Type {$p['name']}.";
            } elseif ($p['kind'] === 'number') {
                $number = self::number($said);

                if ($number === null) {
                    $wrong["values.{$p['key']}"] = 'Type a number, for example 5.4 or <0.1.';
                } else {
                    $out['value'] = str_replace([',', ' '], ['.', ''], $said);
                    $far = ($p['least'] !== '' && $number < (float) $p['least']) || ($p['most'] !== '' && $number > (float) $p['most']);
                    $far && ! $sure && $wrong["values.{$p['key']}"] = 'This is hardly possible. Look at the machine again. Is it right, then tick the box below.';
                    $out['flag'] = $range === null ? 'none' : self::flag($number, $range);
                }
            } elseif ($p['kind'] === 'pick') {
                $word = array_values(array_filter($p['words'], fn (array $w): bool => $w['word'] === $said))[0] ?? null;
                $word === null ? $wrong["values.{$p['key']}"] = 'Choose one of the words.' : $out['flag'] = $word['flag'];
            } else {
                mb_strlen($said) > 500 && $wrong["values.{$p['key']}"] = 'Use at most 500 letters.';
            }

            $values[] = $out;
        }

        return $wrong === [] ? $values : throw ValidationException::withMessages($wrong);
    }

    /**
     * The range of the laboratory for this person. Null: it has none, and then we say so.
     *
     * @param  Part  $part
     * @return ?Range
     */
    public function range(array $part, Patient $patient, Carbon $on): ?array
    {
        $age = (int) Carbon::parse($patient->birth_date)->diffInYears($on);

        foreach ($part['ranges'] as $r) {
            if (($r['sex'] === 'any' || $r['sex'] === $patient->sex) && $age >= $r['from'] && ($r['to'] === null || $age <= $r['to'])) {
                return $r;
            }
        }

        return null;
    }

    /** "5,4", "< 0.1" and "-2" are numbers. */
    public static function number(string $typed): ?float
    {
        return preg_match('/^[<>]?-?\d{1,7}(\.\d{1,4})?$/', str_replace([',', ' '], ['.', ''], $typed)) === 1 ? (float) ltrim(str_replace([',', ' '], ['.', ''], $typed), '<>') : null;
    }

    /** @param  Range  $r */
    private static function flag(float $n, array $r): string
    {
        return match (true) {
            ($r['callLow'] !== '' && $n < (float) $r['callLow']) || ($r['callHigh'] !== '' && $n > (float) $r['callHigh']) => 'call',
            $r['low'] !== '' && $n < (float) $r['low'] => 'low',
            $r['high'] !== '' && $n > (float) $r['high'] => 'high',
            default => '',
        };
    }
}
