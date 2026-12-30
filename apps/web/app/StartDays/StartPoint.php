<?php

declare(strict_types=1);

namespace App\StartDays;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What came out of a talk. It stays on top until somebody writes what was done.
 *
 * @property string $id
 * @property 'theatre'|'emergency' $department
 * @property string $talk_id
 * @property bool $serious
 * @property string $words
 * @property ?Carbon $done_at
 * @property ?string $done_by
 * @property ?string $done_words
 * @property string $made_by
 * @property Carbon $created_at
 */
final class StartPoint extends Model
{
    use BelongsToCentre;
    use HasUuids;

    public const ?string UPDATED_AT = null;

    protected $table = 'start_points';

    protected $fillable = ['id', 'department', 'talk_id', 'serious', 'words', 'done_at', 'done_by', 'done_words', 'made_by'];

    protected function casts(): array
    {
        return ['serious' => 'boolean', 'words' => LockedByCentre::class, 'done_words' => LockedByCentre::class, 'done_at' => 'datetime', 'created_at' => 'datetime'];
    }
}
