<?php

declare(strict_types=1);

namespace App\Backup;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A backup that was really put back into an empty database, and what we found there.
 *
 * @property string $id
 * @property string $backup_id
 * @property bool $ok
 * @property int $seconds
 * @property list<array{title: string, ok: bool, note: string}> $checks
 * @property Carbon $created_at
 * @property-read Backup $backup
 */
final class RestoreTest extends Model
{
    use HasUuids;

    public const null UPDATED_AT = null;

    protected $fillable = ['backup_id', 'ok', 'seconds', 'checks'];

    protected function casts(): array
    {
        return ['ok' => 'boolean', 'seconds' => 'integer', 'checks' => 'array'];
    }

    /** @return BelongsTo<Backup, $this> */
    public function backup(): BelongsTo
    {
        return $this->belongsTo(Backup::class);
    }
}
