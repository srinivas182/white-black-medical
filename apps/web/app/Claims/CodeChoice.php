<?php

declare(strict_types=1);

namespace App\Claims;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $claim_id
 * @property string $person_id
 * @property string $kind first, self, asked or back
 * @property array{words: list<string>, taken: list<array{code: string, words: string}>, offered: list<string>, refused: list<string>} $about
 * @property int $offered
 * @property int $taken
 * @property int $own
 * @property array<string, int> $refused
 * @property ?string $why
 * @property Carbon $created_at
 */
final class CodeChoice extends Model
{
    use BelongsToCentre;

    public const UPDATED_AT = null;

    protected $fillable = ['claim_id', 'person_id', 'kind', 'about', 'offered', 'taken', 'own', 'refused', 'why'];

    protected $attributes = ['why' => null];

    protected function casts(): array
    {
        return ['about' => LockedByCentre::class, 'refused' => 'array', 'offered' => 'integer', 'taken' => 'integer', 'own' => 'integer'];
    }
}
