<?php

declare(strict_types=1);

namespace App\Diary;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;

/**
 * A stretch of work on a weekday. A day with a break has two.
 *
 * @property string $staff_member_id
 * @property int $weekday 1 is Monday
 * @property string $starts HH:MM:SS
 * @property string $ends
 */
final class WorkHours extends Model
{
    use BelongsToCentre;

    public $timestamps = false;

    protected $table = 'work_hours';

    protected $fillable = ['staff_member_id', 'weekday', 'starts', 'ends'];
}
