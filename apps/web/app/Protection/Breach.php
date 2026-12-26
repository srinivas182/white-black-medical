<?php

declare(strict_types=1);

namespace App\Protection;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Somebody saw, took or lost data that HQ keeps. Lines are only added.
 *
 * @property string $id
 * @property int $number
 * @property string $title
 * @property string $words
 * @property string $whose centres, own or both
 * @property Carbon $found_at
 * @property string $by
 * @property string $key
 * @property Carbon $created_at
 * @property-read Collection<int, BreachStep> $done
 */
final class Breach extends Model
{
    use HasUuids;

    public const null UPDATED_AT = null;

    protected $table = 'hq_breaches';

    protected $fillable = ['title', 'words', 'whose', 'found_at', 'by', 'key'];

    protected function casts(): array
    {
        return ['words' => 'encrypted', 'found_at' => 'datetime', 'number' => 'integer'];
    }

    /** @return HasMany<BreachStep, $this> */
    public function done(): HasMany
    {
        return $this->hasMany(BreachStep::class, 'breach_id');
    }
}
