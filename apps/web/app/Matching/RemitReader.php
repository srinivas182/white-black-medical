<?php

declare(strict_types=1);

namespace App\Matching;

use App\Finance\BankFileReader;
use App\Refusal;
use Closure;

/**
 * Reads the list that a medical aid sends with its payment, as a table (CSV). Each medical aid names its columns differently.
 *
 * @phpstan-type Row array{ours: string, member: string, patient: string, day: ?string, asked: ?int, paid: int, words: string, reference: string, on: ?string}
 */
final readonly class RemitReader
{
    public function __construct(private MatchRules $rules) {}

    /**
     * @param  Closure(list<string>): ?array<string, int>  $known
     * @return non-empty-list<Row>
     */
    public function read(string $file, Closure $known): array
    {
        $cells = BankFileReader::cells(BankFileReader::letters($file));
        [$at, $columns] = $this->head($cells, $known) ?? throw UnknownColumns::in($cells);
        $rows = [];

        foreach (array_slice($cells, $at + 1) as $row) {
            $of = fn (string $key): string => isset($columns[$key]) ? trim($row[$columns[$key]] ?? '') : '';

            // Below the list stand sums: no number and no member.
            if (preg_match('/\d/', $of('ours').$of('member')) !== 1 || preg_match('/\d/', $of('paid')) !== 1) {
                continue;
            }

            $rows[] = [
                'ours' => mb_substr($of('ours'), 0, 40), 'member' => mb_substr($of('member'), 0, 40), 'patient' => mb_substr($of('patient'), 0, 80), 'day' => $of('day') === '' ? null : BankFileReader::day($of('day')),
                'asked' => $of('asked') === '' ? null : BankFileReader::cents($of('asked')), 'paid' => BankFileReader::cents($of('paid')), 'words' => mb_substr($of('words'), 0, 200),
                'reference' => mb_substr($of('reference'), 0, 60), 'on' => $of('on') === '' ? null : BankFileReader::day($of('on')),
            ];
        }

        return $rows === [] ? throw new Refusal('There is no claim in this file. Download the list of the payment again, as CSV.') : $rows;
    }

    /**
     * @param  list<list<string>>  $cells
     * @param  Closure(list<string>): ?array<string, int>  $known
     * @return ?array{int, array<string, int>}
     */
    private function head(array $cells, Closure $known): ?array
    {
        foreach (array_slice($cells, 0, 30) as $i => $row) {
            $names = BankFileReader::names($row);
            $columns = $known($names) ?? array_filter(array_map(fn (array $c): ?int => BankFileReader::find($names, $c['names']), $this->rules->columns), is_int(...));

            if (isset($columns['paid']) && (isset($columns['ours']) || isset($columns['member'], $columns['day']))) {
                return [$i, $columns];
            }
        }

        return null;
    }
}
