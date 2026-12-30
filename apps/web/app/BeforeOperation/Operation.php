<?php

declare(strict_types=1);

namespace App\BeforeOperation;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One operation of a planned stay, seen from the days before it.
 *
 * @property string $id
 * @property string $plan_id
 * @property string $sheet_id
 * @property ?Carbon $at
 * @property ?string $tell
 * @property ?Carbon $reminded_for
 * @property string $made_by
 * @property ?Carbon $off_at
 * @property Carbon $created_at
 */
final class Operation extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'operations';

    public const ?string UPDATED_AT = null;

    protected $fillable = ['plan_id', 'sheet_id', 'at', 'tell', 'reminded_for', 'made_by', 'off_by', 'off_at'];

    protected $attributes = ['at' => null, 'tell' => null, 'reminded_for' => null, 'off_by' => null, 'off_at' => null];

    protected function casts(): array
    {
        return ['at' => 'datetime', 'reminded_for' => 'datetime', 'off_at' => 'datetime', 'created_at' => 'datetime'];
    }
}
