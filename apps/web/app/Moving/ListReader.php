<?php

declare(strict_types=1);

namespace App\Moving;

use App\Refusal;
use App\Start\StartRules;
use Closure;

/** Reads a table that was saved as CSV, whatever sign stands between the columns. */
final readonly class ListReader
{
    private const string HELP = 'Save the list as CSV and try again. In Excel: Save as, CSV UTF-8.';

    public function __construct(private StartRules $rules) {}

    /** @return array{names: list<string>, lines: array<int, list<string>>} The key is the number of the line in the file */
    public function read(string $file): array
    {
        $names = null;
        $lines = [];
        $this->each($file, function (array $cells, int $number) use (&$names, &$lines): void {
            if ($names === null) {
                $names = $cells;

                return;
            }

            count($lines) >= $this->rules->import['mostRows'] && throw new Refusal("This list has more than {$this->rules->import['mostRows']} lines. Cut it into two files.");
            $lines[$number] = array_slice(array_pad($cells, count($names), ''), 0, count($names));
        });
        ($names === null || count($names) < 2) && throw new Refusal('We find no columns in this file. '.self::HELP);
        $lines === [] && throw new Refusal('There is only one line in this file. The first line has to be the names of the columns.');

        return ['names' => $names, 'lines' => $lines];
    }

    /**
     * One line after the other, so a long list does not fill the memory. Empty lines are left out.
     *
     * @param  Closure(list<string>, int): void  $line  With the number of the line in the file
     */
    public function each(string $file, Closure $line): void
    {
        str_starts_with($file, "PK\x03\x04") && throw new Refusal('This is an Excel file. '.self::HELP);
        $text = $this->letters($file);
        $sign = $this->between($text);
        $stream = fopen('php://memory', 'r+b') ?: throw new Refusal(self::HELP);
        fwrite($stream, $text);
        rewind($stream);
        $number = 0;

        while (($cells = fgetcsv($stream, null, $sign, '"', '')) !== false) {
            $number++;
            $cells = array_map(fn (?string $c): string => mb_substr(trim(str_replace("\0", '', (string) $c)), 0, 200), array_slice($cells, 0, 60));
            implode('', $cells) === '' || $line($cells, $number);
        }

        fclose($stream);
    }

    private function letters(string $file): string
    {
        $text = match (true) {
            str_starts_with($file, "\xFF\xFE") => mb_convert_encoding(substr($file, 2), 'UTF-8', 'UTF-16LE'),
            str_starts_with($file, "\xFE\xFF") => mb_convert_encoding(substr($file, 2), 'UTF-8', 'UTF-16BE'),
            str_starts_with($file, "\xEF\xBB\xBF") => substr($file, 3),
            mb_check_encoding($file, 'UTF-8') => $file,
            default => mb_convert_encoding($file, 'UTF-8', 'Windows-1252'),
        };

        return str_contains($text, "\0") ? throw new Refusal('We cannot read this file. '.self::HELP) : str_replace(["\r\n", "\r"], "\n", $text);
    }

    private function between(string $text): string
    {
        $first = strtok($text, "\n") ?: '';
        $counts = array_combine([',', ';', "\t", '|'], array_map(fn (string $s): int => count(str_getcsv($first, $s, '"', '')), [',', ';', "\t", '|']));
        arsort($counts);

        return (string) array_key_first($counts);
    }
}
