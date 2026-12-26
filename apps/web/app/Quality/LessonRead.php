<?php

declare(strict_types=1);

namespace App\Quality;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A colleague has read it.
 *
 * @property string $lesson_id
 * @property string $staff_member_id
 * @property Carbon $created_at
 */
final class LessonRead extends Model
{
    use BelongsToCentre, HasUuids;

    public const null UPDATED_AT = null;

    protected $table = 'lesson_reads';

    protected $fillable = ['lesson_id', 'staff_member_id'];

    protected function casts(): array
    {
        return [];
    }
}
