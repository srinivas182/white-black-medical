<?php

declare(strict_types=1);

namespace App\Monitors;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * "These numbers are not true, the clip had fallen off." The numbers stay, crossed out.
 *
 * @property string $id
 * @property string $key
 * @property string $case_id
 * @property ?string $sign
 * @property Carbon $since
 * @property Carbon $till
 * @property string $words
 * @property string $made_by
 * @property ?string $undone_by
 * @property ?Carbon $undone_at
 * @property Carbon $created_at
 */
final class MonitorMark extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['key', 'case_id', 'sign', 'since', 'till', 'words', 'made_by', 'undone_by', 'undone_at'];

    protected $attributes = ['undone_by' => null, 'undone_at' => null];

    protected function casts(): array
    {
        return ['since' => 'datetime', 'till' => 'datetime', 'words' => LockedByCentre::class, 'undone_at' => 'datetime', 'created_at' => 'datetime'];
    }
}
