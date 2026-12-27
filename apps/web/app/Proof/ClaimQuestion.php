<?php

declare(strict_types=1);

namespace App\Proof;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A question of the person at the medical aid.
 *
 * @property string $id
 * @property string $door_id
 * @property string $key
 * @property string $words
 * @property ?string $answer
 * @property ?string $answered_by
 * @property ?Carbon $answered_at
 * @property Carbon $created_at
 */
final class ClaimQuestion extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'claim_questions';

    protected $fillable = ['door_id', 'key', 'words', 'answer', 'answered_by', 'answered_at'];

    protected function casts(): array
    {
        return ['words' => LockedByCentre::class, 'answer' => LockedByCentre::class, 'answered_at' => 'datetime'];
    }
}
