<?php

declare(strict_types=1);

namespace App\Messages;

/** @property ?string $about */
final class HqMessage extends Message
{
    protected $table = 'hq_messages';

    protected function casts(): array
    {
        return [...parent::casts(), 'phone' => 'encrypted', 'values' => 'encrypted:array'];
    }
}
