<?php

declare(strict_types=1);

namespace App\WardPlan;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A question to the champions. The answer helps every ward.
 *
 * @property string $id
 * @property string $ward_id
 * @property string $words
 * @property string $key
 * @property ?string $answer
 * @property ?string $answered_by
 * @property ?Carbon $answered_at
 * @property string $made_by
 * @property Carbon $created_at
 */
final class WardQuestion extends Model
{
    use BelongsToCentre;
    use HasUuids;

    public const ?string UPDATED_AT = null;

    protected $table = 'ward_questions';

    protected $fillable = ['ward_id', 'words', 'key', 'answer', 'answered_by', 'answered_at', 'made_by'];

    protected function casts(): array
    {
        return ['words' => LockedByCentre::class, 'answer' => LockedByCentre::class, 'answered_at' => 'datetime', 'created_at' => 'datetime'];
    }
}
