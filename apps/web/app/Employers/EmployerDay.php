<?php

declare(strict_types=1);

namespace App\Employers;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $employer_id
 * @property string $day
 * @property string $starts
 * @property string $ends
 * @property int $minutes
 * @property int $at_once
 * @property string $place here or there
 * @property ?string $address
 * @property string $check_name
 * @property int $cents
 * @property string $vat_kind
 * @property string $state open or off
 * @property string $made_by
 */
final class EmployerDay extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'employer_days';

    protected $fillable = ['employer_id', 'day', 'starts', 'ends', 'minutes', 'at_once', 'place', 'address', 'check_name', 'cents', 'vat_kind', 'state', 'made_by'];

    protected $attributes = ['state' => 'open', 'address' => null];

    protected function casts(): array
    {
        return ['minutes' => 'integer', 'at_once' => 'integer', 'cents' => 'integer'];
    }

    /** @return list<string> Each time, once */
    public function times(): array
    {
        $of = fn (string $t): int => 60 * (int) substr($t, 0, 2) + (int) substr($t, 3, 2);
        $found = [];

        for ($m = $of($this->starts); $m + $this->minutes <= $of($this->ends); $m += $this->minutes) {
            $found[] = sprintf('%02d:%02d', intdiv($m, 60), $m % 60);
        }

        return $found;
    }
}
