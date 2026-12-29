<?php

declare(strict_types=1);

namespace App\Wards;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * How much the hospital wants to ask before a stay. Its own rule, and only a proposal. The newest line counts.
 *
 * @property int $id
 * @property string $who own or aid
 * @property string $way none, part or fixed
 * @property ?int $percent Of what the patient pays at most
 * @property ?int $cents
 * @property string $made_by
 * @property Carbon $created_at
 */
final class DepositRule extends Model
{
    use BelongsToCentre;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['who', 'way', 'percent', 'cents', 'made_by'];

    protected $table = 'stay_deposit_rules';

    protected function casts(): array
    {
        return ['percent' => 'integer', 'cents' => 'integer'];
    }
}
