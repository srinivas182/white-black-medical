<?php

declare(strict_types=1);

namespace App\Protection;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $breach_id
 * @property string $step
 * @property bool $skipped
 * @property string $words
 * @property string $by
 * @property Carbon $created_at
 */
final class BreachStep extends Model
{
    use HasUuids;

    public const null UPDATED_AT = null;

    protected $table = 'hq_breach_steps';

    protected $fillable = ['breach_id', 'step', 'skipped', 'words', 'by'];

    protected function casts(): array
    {
        return ['words' => 'encrypted', 'skipped' => 'boolean'];
    }
}
