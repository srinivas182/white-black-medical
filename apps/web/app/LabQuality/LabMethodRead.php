<?php

declare(strict_types=1);

namespace App\LabQuality;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Somebody has read and understood one version. Nobody can take it back.
 *
 * @property int $id
 * @property string $version_id
 * @property string $staff_member_id
 * @property Carbon $created_at
 */
final class LabMethodRead extends Model
{
    use BelongsToCentre;

    public const null UPDATED_AT = null;

    protected $fillable = ['version_id', 'staff_member_id'];
}
