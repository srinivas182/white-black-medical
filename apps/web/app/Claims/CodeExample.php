<?php

declare(strict_types=1);

namespace App\Claims;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $words
 * @property list<array{code: string, words: string}> $codes
 * @property string $why
 * @property string $made_by
 * @property ?string $stopped_by
 * @property ?Carbon $stopped_at
 * @property Carbon $created_at
 */
final class CodeExample extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['words', 'codes', 'why', 'made_by', 'stopped_by', 'stopped_at'];

    protected $attributes = ['stopped_by' => null, 'stopped_at' => null];

    protected function casts(): array
    {
        return ['words' => LockedByCentre::class, 'codes' => LockedByCentre::class, 'why' => LockedByCentre::class, 'stopped_at' => 'datetime'];
    }
}
