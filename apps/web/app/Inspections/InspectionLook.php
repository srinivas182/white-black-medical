<?php

declare(strict_types=1);

namespace App\Inspections;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Each time that an inspector opened something. Nobody can change it.
 *
 * @property int $id
 * @property string $inspection_id
 * @property ?string $file_id
 * @property string $what
 * @property Carbon $created_at
 */
final class InspectionLook extends Model
{
    use BelongsToCentre;

    public const null UPDATED_AT = null;

    protected $table = 'inspection_looks';

    protected $fillable = ['inspection_id', 'file_id', 'what'];
}
