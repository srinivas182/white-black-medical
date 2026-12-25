<?php

declare(strict_types=1);

namespace App\Updates;

/**
 * Reads a change of the tables before it runs. While an update goes round, the old and the new program use the same tables,
 * and going back means that the old program meets the new tables. So: add first, remove in a later release.
 */
final readonly class TableChanges
{
    /** Above the line, with the reason. A person has looked. */
    public const string LOOKED = '// The program before this one still works:';

    private const array NEVER = [
        '/(?:->|Schema::)(drop\w*|rename\w*)\(/' => 'removes or renames something that the old program still uses',
        '/\b(drop\s+(table|column)|alter\s+table\s+\S+\s+(drop|rename)|truncate\s+(table\s+)?\w)/i' => 'removes or renames something that the old program still uses',
        '/->change\(\)/' => 'changes a column that the old program still uses',
        '/\bset\s+not\s+null\b/i' => 'asks for something that the old program does not write',
    ];

    /** @return list<string> What would break the old program */
    public static function problems(string $code): array
    {
        $up = (string) preg_replace('/public function down\(\).*/s', '', $code);
        $lines = explode("\n", $up);
        $problems = [];
        $old = false;

        foreach ($lines as $i => $line) {
            $looked = $i > 0 && str_contains($lines[$i - 1], self::LOOKED) && mb_strlen(trim(explode(self::LOOKED, $lines[$i - 1])[1])) >= 10;
            // Inside a change of a table that is there already.
            $old = str_contains($line, 'Schema::table(') || ($old && ! str_contains($line, 'Schema::create('));
            // A right taken from the app user, such as "revoke delete, truncate", is no change of the table.
            $text = (string) preg_replace('/\brevoke\b[^\'"]*/i', '', $line);

            if ($looked || str_starts_with(trim($line), '//')) {
                continue;
            }

            foreach (self::NEVER as $pattern => $why) {
                preg_match($pattern, $text) === 1 && $problems[] = 'Line '.($i + 1)." {$why}.";
            }

            if ($old && preg_match('/\$table->(?!comment|index|unique|primary|foreign\(|drop|rename)\w+\(/', $text) === 1 && preg_match('/->(nullable|default|useCurrent|change|storedAs|virtualAs|drop\w*|rename\w*)\(/', $text) !== 1) {
                $problems[] = 'Line '.($i + 1).' adds a column that the old program does not fill. Give it a default, or let it be empty.';
            }

            $old = $old && ! str_contains($line, '});') && ! (str_contains($line, 'Schema::table(') && str_ends_with(rtrim($line), ');'));
        }

        return array_values(array_unique($problems));
    }
}
