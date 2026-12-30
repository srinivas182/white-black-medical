<?php

declare(strict_types=1);

namespace App\FamilySays;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * How it was, in the words of a patient or somebody of the family. Never changed.
 *
 * @property string $id
 * @property ?string $link_id
 * @property ?string $name Null: said without a name
 * @property string $about
 * @property int $hard
 * @property string $words
 * @property ?string $made_by
 * @property Carbon $created_at
 * @property Collection<int, FamilySayLine> $lines
 */
final class FamilySay extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['link_id', 'name', 'about', 'hard', 'words', 'made_by', 'key'];

    protected $attributes = ['link_id' => null, 'name' => null, 'made_by' => null];

    protected function casts(): array
    {
        return ['name' => LockedByCentre::class, 'words' => LockedByCentre::class, 'hard' => 'integer', 'created_at' => 'datetime'];
    }

    /** @return HasMany<FamilySayLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(FamilySayLine::class, 'say_id')->orderBy('id');
    }

    public function answer(): ?FamilySayLine
    {
        return $this->lines->firstWhere('kind', 'answer');
    }

    /** @return 'new'|'look'|'hq'|'done' */
    public function state(): string
    {
        return $this->answer() !== null ? 'done' : ($this->lines->contains('kind', 'hq') ? 'hq' : ($this->lines->isEmpty() ? 'new' : 'look'));
    }
}
