<?php

declare(strict_types=1);

namespace App\Files;

use Illuminate\Http\Response;

/** A file for Excel and for the program of an accountant. */
final class Table
{
    /** @param  list<list<string>>  $lines */
    public static function download(array $lines, string $name): Response
    {
        $text = implode("\r\n", array_map(fn (array $line): string => implode(',', array_map(self::cell(...), $line)), $lines))."\r\n";

        // The mark at the start tells Excel that the letters are UTF-8.
        return response("\u{FEFF}".$text, 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="'.$name.'.csv"', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    /** A program for tables runs a cell that begins like a sum. A quote in front stops that. */
    public static function cell(string $value): string
    {
        $value = preg_match('/^\s*[=+\-@\t\r\n＝＋－＠]/u', $value) === 1 && ! is_numeric($value) ? "'{$value}" : $value;

        return '"'.str_replace('"', '""', $value).'"';
    }

    public static function money(int $cents): string
    {
        return ($cents < 0 ? '-' : '').intdiv(abs($cents), 100).'.'.str_pad((string) (abs($cents) % 100), 2, '0', STR_PAD_LEFT);
    }
}
