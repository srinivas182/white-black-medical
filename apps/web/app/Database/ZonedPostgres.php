<?php

declare(strict_types=1);

namespace App\Database;

use Illuminate\Database\PostgresConnection;
use Illuminate\Database\Query\Grammars\PostgresGrammar;

/**
 * Laravel sends a moment to the database without its zone. "Today in Johannesburg" then became midnight in London:
 * two hours wrong in each question about a day. Here each moment goes with its zone.
 */
final class ZonedPostgres extends PostgresConnection
{
    protected function getDefaultQueryGrammar(): PostgresGrammar
    {
        return new class($this) extends PostgresGrammar
        {
            public function getDateFormat(): string
            {
                return 'Y-m-d H:i:sP';
            }
        };
    }
}
