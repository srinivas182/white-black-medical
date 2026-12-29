<?php

declare(strict_types=1);

namespace App\FirstHour;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * From one person to another. It is written once, and somebody else takes over.
 *
 * @property string $id
 * @property string $arrival_id
 * @property string $key
 * @property ?string $form_id
 * @property list<array{title: string, words: string}> $body
 * @property ?string $goes
 * @property string $made_by
 * @property ?string $taken_by
 * @property ?Carbon $taken_at
 * @property ?Carbon $back_at
 * @property Carbon $created_at
 */
final class ArrivalHandover extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'arrival_handovers';

    public const ?string UPDATED_AT = null;

    protected $fillable = ['arrival_id', 'key', 'form_id', 'body', 'goes', 'made_by', 'taken_by', 'taken_at', 'back_at'];

    protected $attributes = ['form_id' => null, 'goes' => null, 'taken_by' => null, 'taken_at' => null, 'back_at' => null];

    protected function casts(): array
    {
        return ['body' => LockedByCentre::class, 'goes' => LockedByCentre::class, 'taken_at' => 'datetime', 'back_at' => 'datetime', 'created_at' => 'datetime'];
    }
}
