<?php

declare(strict_types=1);

namespace App\Connections;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Keys of an outside service. HQ has its own, and so has each centre.
 *
 * @property string $id
 * @property string $kind sms, whatsapp or email
 * @property string $service
 * @property array<string, string> $keys
 * @property bool $active
 * @property ?Carbon $tested_at
 * @property ?bool $test_ok
 * @property ?string $test_note
 */
abstract class Connection extends Model
{
    use HasUuids;

    protected $fillable = ['kind', 'service', 'keys', 'active', 'shared', 'tested_at', 'test_ok', 'test_note'];

    protected $hidden = ['keys'];

    protected $attributes = ['active' => true, 'tested_at' => null, 'test_ok' => null, 'test_note' => null];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'test_ok' => 'boolean', 'tested_at' => 'datetime'];
    }
}
