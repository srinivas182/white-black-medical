<?php

declare(strict_types=1);

namespace App\Checks;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One look at a risk. Nobody can change it.
 *
 * @property int $id
 * @property string $risk_id
 * @property int $likely
 * @property int $bad
 * @property string $words
 * @property string $by_id
 * @property Carbon $created_at
 */
final class RiskLine extends Model
{
    use BelongsToCentre;

    public const null UPDATED_AT = null;

    protected $table = 'quality_risk_lines';

    protected $fillable = ['risk_id', 'likely', 'bad', 'words', 'by_id'];

    protected function casts(): array
    {
        return ['words' => LockedByCentre::class, 'likely' => 'integer', 'bad' => 'integer'];
    }
}
