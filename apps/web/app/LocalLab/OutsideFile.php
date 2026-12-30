<?php

declare(strict_types=1);

namespace App\LocalLab;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One file of results that was read. The file itself is not kept, only what came out of it. No name of a patient.
 *
 * @property string $id
 * @property string $lab_id
 * @property array{number: string, signed: string, day: string, now: int, look: list<array{code: string, test: string, words: string}>} $body
 * @property int $taken
 * @property int $same
 * @property int $look
 * @property string $made_by
 * @property Carbon $created_at
 */
final class OutsideFile extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['lab_id', 'body', 'taken', 'same', 'look', 'made_by'];

    protected function casts(): array
    {
        return ['body' => LockedByCentre::class, 'taken' => 'integer', 'same' => 'integer', 'look' => 'integer', 'created_at' => 'datetime'];
    }
}
