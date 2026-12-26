<?php

declare(strict_types=1);

namespace App\HomeCare;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One thing to do, in the words of the patient. When it is changed, the old one ends and a new one begins.
 *
 * @property string $id
 * @property string $help_id
 * @property string $what
 * @property bool $medicine
 * @property list<string> $times
 * @property list<int> $days 1 is Monday. Empty: each day
 * @property string $from_on
 * @property ?string $until_on
 */
final class HomeTask extends Model
{
    use HasUuids;

    protected $fillable = ['help_id', 'what', 'medicine', 'times', 'days', 'from_on', 'until_on'];

    protected $attributes = ['medicine' => false, 'until_on' => null];

    protected function casts(): array
    {
        return ['what' => 'encrypted', 'medicine' => 'boolean', 'times' => 'array', 'days' => 'array'];
    }

    public function isOn(string $day): bool
    {
        return $day >= $this->from_on && ($this->until_on === null || $day <= $this->until_on) && ($this->days === [] || in_array(Carbon::parse($day)->dayOfWeekIso, $this->days, true));
    }
}
