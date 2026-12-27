<?php

declare(strict_types=1);

namespace App\Proof;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Each time that somebody opened something. Nobody can change it.
 *
 * @property int $id
 * @property string $door_id
 * @property string $what
 * @property Carbon $created_at
 */
final class ClaimLook extends Model
{
    use BelongsToCentre;

    public const null UPDATED_AT = null;

    protected $table = 'claim_looks';

    protected $fillable = ['door_id', 'what'];
}
