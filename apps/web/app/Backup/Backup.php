<?php

declare(strict_types=1);

namespace App\Backup;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One backup of the database of this cell. Lines are only added.
 *
 * @property string $id
 * @property string $path
 * @property string $state made or failed
 * @property ?string $reason
 * @property int $bytes
 * @property ?string $sha256
 * @property int $seconds
 * @property array<string, int> $tables
 * @property ?array<string, int> $sums Amounts of money per column. Null: made before we did this
 * @property array{known: int, missing: int} $files
 * @property Carbon $created_at
 */
final class Backup extends Model
{
    use HasUuids;

    public const null UPDATED_AT = null;

    protected $fillable = ['path', 'state', 'reason', 'bytes', 'sha256', 'seconds', 'tables', 'sums', 'files'];

    protected function casts(): array
    {
        return ['bytes' => 'integer', 'seconds' => 'integer', 'tables' => 'array', 'sums' => 'array', 'files' => 'array'];
    }
}
