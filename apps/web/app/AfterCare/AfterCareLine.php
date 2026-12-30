<?php

declare(strict_types=1);

namespace App\AfterCare;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One step with its time and a name. Nobody can change it.
 *
 * @property int $id
 * @property string $after_care_id
 * @property string $kind
 * @property array<string, string> $body
 * @property string $made_by
 * @property Carbon $created_at
 */
final class AfterCareLine extends Model
{
    use BelongsToCentre;

    protected $table = 'after_care_lines';

    public const ?string UPDATED_AT = null;

    protected $fillable = ['after_care_id', 'kind', 'body', 'made_by'];

    protected function casts(): array
    {
        return ['body' => LockedByCentre::class, 'created_at' => 'datetime'];
    }
}
