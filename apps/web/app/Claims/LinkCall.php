<?php

declare(strict_types=1);

namespace App\Claims;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One exchange with the service. No name, no membership and no illness, so it can stay in clear words. Nobody can change it.
 *
 * @property int $id
 * @property string $job_id
 * @property string $what ask, send, status or answer
 * @property string $result yes, no, new, silent or failed
 * @property int $ms
 * @property Carbon $created_at
 */
final class LinkCall extends Model
{
    use BelongsToCentre;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['job_id', 'what', 'result', 'ms'];

    protected function casts(): array
    {
        return ['ms' => 'integer'];
    }
}
