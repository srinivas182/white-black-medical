<?php

declare(strict_types=1);

namespace App\Hosting;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * How big this cell was on one day. Sums only.
 *
 * @property string $day
 * @property int $centres
 * @property int $database_bytes
 * @property ?int $file_bytes Null: the store of files did not answer
 * @property int $messages Of the last 30 days, that HQ pays
 * @property array<string, array{centres: int, patients: int, messages: int}> $packages
 * @property list<array{name: string, bytes: int}> $tables
 * @property Carbon $created_at
 */
final class CellSize extends Model
{
    public const ?string UPDATED_AT = null;

    public $incrementing = false;

    protected $primaryKey = 'day';

    protected $keyType = 'string';

    protected $table = 'cell_sizes';

    protected $fillable = ['day', 'centres', 'database_bytes', 'file_bytes', 'messages', 'packages', 'tables'];

    protected function casts(): array
    {
        return ['centres' => 'integer', 'database_bytes' => 'integer', 'file_bytes' => 'integer', 'messages' => 'integer', 'packages' => 'array', 'tables' => 'array'];
    }
}
