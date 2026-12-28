<?php

declare(strict_types=1);

namespace App\Matching;

use App\Finance\BankFileReader;
use Exception;

/** A file with names that we do not know. A person says once which column is what. */
final class UnknownColumns extends Exception
{
    /**
     * @param  list<string>  $names
     * @param  list<list<string>>  $examples
     */
    public function __construct(public readonly string $mark, public readonly array $names, public readonly array $examples)
    {
        parent::__construct('We do not know the columns of this file yet. Say which is which. You do this once.');
    }

    /** @param  list<list<string>>  $cells */
    public static function in(array $cells): self
    {
        // The names stand in the first of the widest rows. Above it are lines with one or two words.
        $wide = fn (array $row): int => count(array_filter($row, fn (string $c): bool => $c !== ''));
        $most = max([0, ...array_map($wide, array_slice($cells, 0, 30))]);
        $at = (int) array_key_first(array_filter(array_slice($cells, 0, 30), fn (array $r): bool => $wide($r) === $most));

        return new self(Shapes::mark(BankFileReader::names($cells[$at] ?? [])), self::short(BankFileReader::names($cells[$at] ?? [])), array_map(self::short(...), array_slice($cells, $at + 1, 2)));
    }

    /**
     * Without long numbers.
     *
     * @param  list<string>  $row
     * @return list<string>
     */
    private static function short(array $row): array
    {
        return array_map(BankFileReader::words(...), array_slice($row, 0, 30));
    }
}
