<?php

declare(strict_types=1);

namespace App\Finance;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Somebody looked at money that does not fit, and wrote why. It changes no money.
 *
 * @property string $id
 * @property string $about
 * @property string $target
 * @property int $cents
 * @property string $words
 * @property string $made_by
 * @property ?Carbon $over_at
 * @property Carbon $created_at
 */
final class MoneyAnswer extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['about', 'target', 'cents', 'words', 'made_by', 'over_at', 'over_by'];

    protected $attributes = ['over_at' => null, 'over_by' => null];

    protected function casts(): array
    {
        return ['cents' => 'integer', 'words' => LockedByCentre::class, 'over_at' => 'datetime'];
    }
}
