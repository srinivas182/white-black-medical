<?php

declare(strict_types=1);

namespace App\Watch;

use App\Access\HqAbility;
use App\Country\Country;
use App\Identity\HqMember;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Who is called first and second in one week, Monday 08:00 to Monday 08:00 in South Africa.
 *
 * @property string $start
 * @property string $first_id
 * @property ?string $second_id
 * @property string $by
 */
final class DutyWeek extends Model
{
    protected $primaryKey = 'start';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = ['start', 'first_id', 'second_id', 'by'];

    /** The Monday of the week that is on now. On a Monday before 08:00 it is still the week before. */
    public static function current(): Carbon
    {
        return now(Country::zone())->subHours(8)->startOfWeek();
    }

    /**
     * Who is planned now and still works here.
     *
     * @return array{?HqMember, ?HqMember}
     */
    public static function people(): array
    {
        $week = self::query()->find(self::current()->toDateString());
        $find = function (?string $id): ?HqMember {
            $member = $id === null ? null : HqMember::query()->find($id);

            return $member !== null && $member->may(HqAbility::KeepRunning) ? $member : null;
        };

        return [$find($week?->first_id), $find($week?->second_id)];
    }
}
