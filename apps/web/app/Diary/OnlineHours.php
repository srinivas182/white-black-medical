<?php

declare(strict_types=1);

namespace App\Diary;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;

/**
 * A stretch on a weekday only for online visits, for example an evening at home.
 *
 * @property string $staff_member_id
 * @property int $weekday 1 is Monday
 * @property string $starts HH:MM:SS
 * @property string $ends
 */
final class OnlineHours extends Model
{
    use BelongsToCentre;

    public $timestamps = false;

    protected $table = 'online_hours';

    protected $fillable = ['staff_member_id', 'weekday', 'starts', 'ends'];
}
