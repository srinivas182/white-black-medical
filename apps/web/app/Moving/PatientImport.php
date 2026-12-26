<?php

declare(strict_types=1);

namespace App\Moving;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * An old list of patients, from reading to saving. The lines are thrown away at the end.
 *
 * @property string $id
 * @property string $centre_id
 * @property string $file
 * @property string $state columns, checking, look, saving, done, undone or thrown
 * @property ?list<array{name: string, samples: list<string>}> $columns
 * @property ?list<?string> $fields
 * @property string $date_order dmy, mdy or ymd
 * @property int $rows
 * @property string $made_by
 * @property ?Carbon $done_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class PatientImport extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['file', 'state', 'columns', 'fields', 'date_order', 'rows', 'made_by', 'key', 'done_at'];

    protected $attributes = ['state' => 'columns', 'date_order' => 'dmy', 'fields' => null, 'done_at' => null];

    protected function casts(): array
    {
        return ['file' => LockedByCentre::class, 'columns' => LockedByCentre::class, 'fields' => 'array', 'rows' => 'integer', 'done_at' => 'datetime'];
    }

    /** @return HasMany<ImportRow, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(ImportRow::class, 'import_id');
    }
}
