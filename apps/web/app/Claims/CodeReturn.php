<?php

declare(strict_types=1);

namespace App\Claims;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $claim_id
 * @property string $person_id
 * @property string $source asked or back
 * @property string $made_by
 * @property Carbon $created_at
 */
final class CodeReturn extends Model
{
    use BelongsToCentre;

    public const UPDATED_AT = null;

    protected $fillable = ['claim_id', 'person_id', 'source', 'made_by'];
}
