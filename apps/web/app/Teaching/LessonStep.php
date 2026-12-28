<?php

declare(strict_types=1);

namespace App\Teaching;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Somebody has done one step of a course. Wrong answers are never kept.
 *
 * @property string $staff_member_id
 * @property string $step
 * @property int $version
 * @property Carbon $created_at
 */
final class LessonStep extends Model
{
    use BelongsToCentre, HasUuids;

    public const null UPDATED_AT = null;

    protected $table = 'lesson_steps';

    protected $fillable = ['staff_member_id', 'step', 'version'];
}
