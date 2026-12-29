<?php

declare(strict_types=1);

namespace App\FirstHour;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One thing that happened, with its time and a name. Nobody can change it.
 *
 * @property int $id
 * @property string $arrival_id
 * @property string $key
 * @property string $kind
 * @property array<string, mixed> $body
 * @property string $made_by
 * @property Carbon $created_at
 */
final class ArrivalLine extends Model
{
    use BelongsToCentre;

    protected $table = 'arrival_lines';

    public const ?string UPDATED_AT = null;

    protected $fillable = ['arrival_id', 'key', 'kind', 'body', 'made_by'];

    protected function casts(): array
    {
        return ['body' => LockedByCentre::class, 'created_at' => 'datetime'];
    }
}
