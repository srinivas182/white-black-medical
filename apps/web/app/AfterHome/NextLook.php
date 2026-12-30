<?php

declare(strict_types=1);

namespace App\AfterHome;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What the next doctor did with the report. Never changed.
 *
 * @property int $id
 * @property string $door_id
 * @property string $key
 * @property string $what opened, wrong, took, asked or answered
 * @property ?array{words: string, of?: int} $words
 * @property string $by
 * @property ?string $staff_id
 * @property Carbon $created_at
 */
final class NextLook extends Model
{
    use BelongsToCentre;

    protected $table = 'next_looks';

    public const ?string UPDATED_AT = null;

    protected $fillable = ['door_id', 'key', 'what', 'words', 'by', 'staff_id'];

    protected $attributes = ['words' => null, 'staff_id' => null];

    protected function casts(): array
    {
        return ['words' => LockedByCentre::class, 'by' => LockedByCentre::class, 'created_at' => 'datetime'];
    }
}
