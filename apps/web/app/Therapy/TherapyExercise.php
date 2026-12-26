<?php

declare(strict_types=1);

namespace App\Therapy;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One exercise for home, in the words of the therapist. A change is a new one: the old ticks keep the old words.
 *
 * @property string $id
 * @property string $plan_id
 * @property array{title: string, how: string, amount: string} $about
 * @property list<int> $days 1 is Monday. Empty: each day
 * @property string $from_on
 * @property ?string $until_on
 */
final class TherapyExercise extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['patient_id', 'plan_id', 'about', 'days', 'from_on', 'until_on', 'made_by'];

    protected $attributes = ['until_on' => null];

    protected function casts(): array
    {
        return ['about' => LockedByCentre::class, 'days' => 'array'];
    }

    public function isFor(Carbon $day): bool
    {
        $date = $day->toDateString();

        return $this->from_on <= $date && ($this->until_on === null || $date <= $this->until_on) && ($this->days === [] || in_array($day->isoWeekday(), $this->days, true));
    }
}
