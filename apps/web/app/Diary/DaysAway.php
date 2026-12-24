<?php

declare(strict_types=1);

namespace App\Diary;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * No reason is kept: it could be about health.
 *
 * @property string $id
 * @property string $staff_member_id
 * @property string $first_day
 * @property string $last_day
 */
final class DaysAway extends Model
{
    use BelongsToCentre, HasUuids;

    public $timestamps = false;

    protected $table = 'days_away';

    protected $fillable = ['staff_member_id', 'first_day', 'last_day'];

    protected function casts(): array
    {
        return ['first_day' => 'string', 'last_day' => 'string'];
    }
}
