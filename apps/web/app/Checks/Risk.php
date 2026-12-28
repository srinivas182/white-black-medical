<?php

declare(strict_types=1);

namespace App\Checks;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Something that can go wrong, what we do about it, and when somebody looks again.
 *
 * @property string $id
 * @property int $number
 * @property string $title
 * @property string $plan
 * @property int $likely
 * @property int $bad
 * @property int $first
 * @property string $for_id
 * @property string $look_on
 * @property string $state open or closed
 * @property Carbon $created_at
 */
final class Risk extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'quality_risks';

    protected $fillable = ['number', 'title', 'plan', 'likely', 'bad', 'first', 'for_id', 'look_on', 'state', 'made_by', 'key'];

    protected function casts(): array
    {
        return ['title' => LockedByCentre::class, 'plan' => LockedByCentre::class, 'number' => 'integer', 'likely' => 'integer', 'bad' => 'integer', 'first' => 'integer'];
    }
}
