<?php

declare(strict_types=1);

namespace App\Finance;

use App\Country\Country;
use App\Matching\UnknownColumns;
use App\Refusal;
use Closure;

/** Reads the file that a person downloaded from the bank: OFX, or a table (CSV). Every bank writes it a little differently. */
final class BankFileReader
{
    private const array DATES = ['date', 'transaction date', 'posting date', 'value date', 'datum', 'trans date', 'date posted'];

    private const array AMOUNTS = ['amount', 'transaction amount', 'bedrag', 'value', 'amount (zar)', 'amount zar'];

    private const array OUTS = ['debit', 'debit amount', 'debits', 'money out', 'money out (zar)', 'debiet', 'withdrawals'];

    private const array INS = ['credit', 'credit amount', 'credits', 'money in', 'money in (zar)', 'krediet', 'deposits'];

    private const array WORDS = ['description', 'transaction description', 'original description', 'details', 'reference', 'memo', 'narrative', 'beskrywing', 'statement description', 'their reference', 'my reference', 'payee'];

    private const string HELP = 'Download the file again as OFX or CSV, and do not open it in Excel first.';

    /**
     * @param  ?Closure(list<string>): ?array<string, int>  $known  Columns that a person has chosen for a file with these names before
     * @return array{account: ?string, lines: non-empty-list<array{day: string, cents: int, words: string}>}
     */
    public static function read(string $file, ?Closure $known = null): array
    {
        $text = self::letters($file);
        $found = preg_match('/<OFX>/i', $text) === 1 ? self::ofx($text) : self::table($text, $known);

        return $found['lines'] === [] ? throw new Refusal('There is no line in this file. '.self::HELP) : $found;
    }

    public static function letters(string $file): string
    {
        $text = match (true) {
            str_starts_with($file, "\xFF\xFE") => mb_convert_encoding(substr($file, 2), 'UTF-8', 'UTF-16LE'),
            str_starts_with($file, "\xFE\xFF") => mb_convert_encoding(substr($file, 2), 'UTF-8', 'UTF-16BE'),
            str_starts_with($file, "\xEF\xBB\xBF") => substr($file, 3),
            mb_check_encoding($file, 'UTF-8') => $file,
            default => mb_convert_encoding($file, 'UTF-8', 'Windows-1252'),
        };

        return ! str_contains($text, "\0") ? $text : throw new Refusal('This is not a file of a bank that we can read. '.self::HELP);
    }

    /** @return array{account: ?string, lines: list<array{day: string, cents: int, words: string}>} */
    private static function ofx(string $text): array
    {
        $lines = [];
        $value = fn (string $in, string $tag): string => preg_match("/<{$tag}>\\s*([^<\\r\\n]*)/i", $in, $m) === 1 ? trim(html_entity_decode($m[1], ENT_QUOTES | ENT_XML1, 'UTF-8')) : '';

        // Some banks leave out the closing marks, so a line ends where the next one begins.
        foreach (array_slice(preg_split('/<STMTTRN>/i', $text) ?: [], 1) as $part) {
            $part = preg_split('/<\/(?:STMTTRN|BANKTRANLIST)>/i', $part)[0] ?? $part;
            $words = array_unique(array_filter([$value($part, 'NAME'), $value($part, 'MEMO')]));
            $lines[] = ['day' => self::day($value($part, 'DTPOSTED')), 'cents' => self::cents($value($part, 'TRNAMT')), 'words' => self::words(implode(' ', $words))];
        }

        $account = preg_replace('/\D/', '', $value($text, 'ACCTID')) ?? '';

        return ['account' => $account === '' ? null : $account, 'lines' => $lines];
    }

    /** @return list<list<string>> */
    public static function cells(string $text): array
    {
        $rows = array_values(array_filter(preg_split('/\r\n|\n|\r/', $text) ?: [], fn (string $r): bool => trim($r, " \t,;\"") !== ''));
        $sign = self::between($rows);

        return array_map(fn (string $r): array => array_map(fn (?string $c): string => trim((string) $c), str_getcsv($r, $sign, '"', '')), $rows);
    }

    /**
     * @param  list<string>  $row
     * @return list<string>
     */
    public static function names(array $row): array
    {
        return array_map(fn (string $c): string => mb_strtolower(trim($c, " :\t")), $row);
    }

    /**
     * @param  ?Closure(list<string>): ?array<string, int>  $known
     * @return array{account: ?string, lines: list<array{day: string, cents: int, words: string}>}
     */
    private static function table(string $text, ?Closure $known): array
    {
        $cells = self::cells($text);
        $at = null;
        $account = null;

        foreach (array_slice($cells, 0, 30) as $i => $row) {
            $names = self::names($row);
            $own = $known === null ? null : $known($names);

            if ($own !== null) {
                $columns = ['day' => $own['day'], 'amount' => $own['amount'] ?? null, 'out' => $own['out'] ?? null, 'in' => $own['in'] ?? null, 'account' => self::find($names, ['account number', 'account', 'account no']), 'words' => array_values(array_filter([$own['words'] ?? null, $own['words2'] ?? null], is_int(...)))];
                $at = $i;

                break;
            }

            $columns = ['day' => self::find($names, self::DATES), 'amount' => self::find($names, self::AMOUNTS), 'out' => self::find($names, self::OUTS), 'in' => self::find($names, self::INS), 'account' => self::find($names, ['account number', 'account', 'account no']), 'words' => array_keys(array_intersect($names, self::WORDS))];

            if ($columns['day'] !== null && ($columns['amount'] !== null || ($columns['out'] !== null && $columns['in'] !== null))) {
                $at = $i;

                break;
            }

            // Lines above the table: "Account Number:, 62012345678".
            if (str_starts_with($names[0], 'account')) {
                $digits = preg_replace('/\D/', '', implode(' ', $row)) ?? '';
                $account = strlen($digits) >= 7 ? substr($digits, 0, 20) : $account;
            }
        }

        if ($at === null) {
            throw $known === null ? new Refusal('We do not find the columns with the day and the amount. '.self::HELP) : UnknownColumns::in($cells);
        }

        $lines = [];

        foreach (array_slice($cells, $at + 1) as $row) {
            $day = $row[$columns['day']] ?? '';

            // Below the table stand sums and words.
            if (preg_match('/\d/', $day) !== 1) {
                continue;
            }

            $cents = $columns['amount'] !== null ? self::cents($row[$columns['amount']] ?? '') : abs(self::cents($row[$columns['in']] ?? '')) - abs(self::cents($row[$columns['out']] ?? ''));

            if ($columns['account'] !== null && $account === null) {
                $digits = preg_replace('/\D/', '', $row[$columns['account']] ?? '') ?? '';
                $account = strlen($digits) >= 7 ? $digits : null;
            }

            $lines[] = ['day' => self::day($day), 'cents' => $cents, 'words' => self::words(implode(' ', array_unique(array_filter(array_map(fn (int $c): string => $row[$c] ?? '', $columns['words'])))))];
        }

        return ['account' => $account, 'lines' => $lines];
    }

    /** @param  list<string>  $rows */
    private static function between(array $rows): string
    {
        $counts = [];

        foreach ([',', ';', "\t"] as $sign) {
            $counts[$sign] = array_sum(array_map(fn (string $r): int => substr_count($r, $sign), array_slice($rows, 0, 30)));
        }

        arsort($counts);

        return (string) array_key_first($counts);
    }

    /**
     * @param  list<string>  $names
     * @param  list<string>  $known
     */
    public static function find(array $names, array $known): ?int
    {
        foreach ($known as $name) {
            $at = array_search($name, $names, true);

            if ($at !== false) {
                return $at;
            }
        }

        return null;
    }

    /** The day comes before the month, as in most countries. A month of 13 means the file is written another way: we do not guess. */
    public static function day(string $typed): string
    {
        $t = trim($typed);
        $months = ['jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12];
        [$y, $m, $d] = match (true) {
            preg_match('/^(\d{4})[\/.-]?(\d{2})[\/.-]?(\d{2})(?!\d{2}[\/.-])/', $t, $f) === 1 => [(int) $f[1], (int) $f[2], (int) $f[3]],
            preg_match('/^(\d{1,2})[\/.-](\d{1,2})[\/.-](\d{4})/', $t, $f) === 1 => [(int) $f[3], (int) $f[2], (int) $f[1]],
            preg_match('/^(\d{1,2})[ -]([a-z]{3})[a-z]*[ -](\d{4})/i', $t, $f) === 1 => [(int) $f[3], $months[strtolower($f[2])] ?? 0, (int) $f[1]],
            default => [0, 0, 0],
        };

        return checkdate($m, $d, $y) && $y > 2000 ? sprintf('%04d-%02d-%02d', $y, $m, $d) : throw new Refusal('We cannot read the day "'.mb_substr($t, 0, 20).'". '.self::HELP);
    }

    /** 1 234,56 or 1,234.56 or (12.30) or 12.30- or R12.30 Dr. */
    public static function cents(string $typed): int
    {
        $t = str_replace(["\u{00A0}", "\u{202F}", ' ', "'"], '', trim($typed));

        if ($t === '' || $t === '-') {
            return 0;
        }

        $sign = preg_quote(Country::here()->sign, '/').'|'.Country::here()->currency;
        $below = preg_match('/^[-\x{2212}(]|-$|dr$/iu', $t) === 1 || preg_match("/^(?:{$sign})-/iu", $t) === 1;
        $plain = preg_replace("/^[-+\\x{2212}(]*(?:{$sign})?[-+]*|\\)$|-$|(?:cr|dr)$/iu", '', $t) ?? '';

        // The last sign with one or two digits behind it is the sign for cents. All others part the thousands.
        if (preg_match('/^(\d{1,3}(?:[.,]\d{3})*|\d+)(?:[.,](\d{1,2})0*)?$/', $plain, $f) !== 1) {
            throw new Refusal('We cannot read the amount "'.mb_substr(trim($typed), 0, 20).'". '.self::HELP);
        }

        $whole = str_replace([',', '.'], '', $f[1]);
        strlen($whole) <= 11 || throw new Refusal('An amount in this file is too high. '.self::HELP);
        $cents = (int) $whole * 100 + (int) str_pad($f[2] ?? '', 2, '0');

        return $below ? -$cents : $cents;
    }

    /** Only what is needed to know the line again. A long number is an account, a card, a phone or an identity number: only its end stays. */
    public static function words(string $said): string
    {
        $said = preg_replace('/[\p{C}\s]+/u', ' ', $said) ?? '';
        $short = fn (array $m): string => '…'.substr(preg_replace('/\D/', '', $m[0]) ?? '', -4);
        $said = preg_replace_callback(['/\d{7,}/', '/(?<!\d)\d{2,4}(?:[ -]\d{2,4}){2,}(?!\d)/'], $short, $said) ?? '';

        return trim(mb_substr($said, 0, 140));
    }
}
