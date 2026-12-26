<?php

declare(strict_types=1);

namespace App\Lab;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What happened to one result: typed, released, called, read, shown. Nobody can change a line.
 *
 * @property int $id
 * @property string $work_id
 * @property string $words
 * @property string $actor
 * @property Carbon $created_at
 */
final class LabResultLine extends Model
{
    use BelongsToCentre;

    public const ?string UPDATED_AT = null;

    protected $table = 'lab_result_lines';

    protected $fillable = ['work_id', 'words', 'actor'];

    protected function casts(): array
    {
        return ['words' => LockedByCentre::class, 'actor' => LockedByCentre::class];
    }
}
