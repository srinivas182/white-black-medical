<?php

declare(strict_types=1);

namespace App\Births;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Somebody looked at mother or baby. Never changed: a line that takes back stands next to it.
 *
 * @property string $id
 * @property string $birth_id
 * @property ?string $baby_id
 * @property string $moment
 * @property string $day
 * @property array{items: array<string, string>, signs: list<string>, words: string} $body
 * @property ?string $undoes_id
 * @property string $made_by
 */
final class BirthCheck extends Model
{
    use BelongsToCentre, HasUuids;

    public const null UPDATED_AT = null;

    protected $fillable = ['birth_id', 'baby_id', 'moment', 'day', 'body', 'undoes_id', 'made_by', 'key'];

    protected function casts(): array
    {
        return ['body' => LockedByCentre::class];
    }
}
