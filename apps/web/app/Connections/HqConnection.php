<?php

declare(strict_types=1);

namespace App\Connections;

/** @property bool $shared Centres without their own connection may use it. */
final class HqConnection extends Connection
{
    protected $table = 'hq_connections';

    protected function casts(): array
    {
        return [...parent::casts(), 'keys' => 'encrypted:array', 'shared' => 'boolean'];
    }
}
