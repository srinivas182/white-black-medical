<?php

declare(strict_types=1);

namespace App\BeforeOperation;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One thing that was said, by the patient or by the hospital. Never changed: the newest counts.
 *
 * @property int $id
 * @property string $operation_id
 * @property string $sheet_id
 * @property string $key
 * @property string $kind answers, times, read, ask, no, again, seen or reply
 * @property array<string, mixed> $body
 * @property string $by
 * @property ?string $staff_id
 * @property Carbon $created_at
 */
final class OperationLine extends Model
{
    use BelongsToCentre;

    protected $table = 'operation_lines';

    public const ?string UPDATED_AT = null;

    protected $fillable = ['operation_id', 'sheet_id', 'key', 'kind', 'body', 'by', 'staff_id'];

    protected $attributes = ['staff_id' => null];

    protected function casts(): array
    {
        return ['body' => LockedByCentre::class, 'by' => LockedByCentre::class, 'created_at' => 'datetime'];
    }
}
