<?php

declare(strict_types=1);

namespace App\Protection;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Something was practised by people. Putting back a backup writes itself down in restore_tests.
 *
 * @property string $id
 * @property string $kind
 * @property string $day
 * @property bool $ok
 * @property int $minutes
 * @property string $words
 * @property string $by
 * @property string $key
 * @property Carbon $created_at
 */
final class Drill extends Model
{
    use HasUuids;

    public const null UPDATED_AT = null;

    protected $table = 'hq_drills';

    protected $fillable = ['kind', 'day', 'ok', 'minutes', 'words', 'by', 'key'];

    protected function casts(): array
    {
        return ['words' => 'encrypted', 'ok' => 'boolean', 'minutes' => 'integer'];
    }
}
