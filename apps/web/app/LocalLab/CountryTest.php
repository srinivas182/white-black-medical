<?php

declare(strict_types=1);

namespace App\LocalLab;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One test with all the names that people use for it in a country. Only names: no code list, no range, no unit.
 *
 * @property string $id
 * @property string $country
 * @property string $title
 * @property list<string> $names
 * @property string $source
 * @property string $made_by
 * @property string $by
 * @property Carbon $created_at
 * @property ?string $checked_by
 * @property ?string $expert
 * @property ?string $expert_is
 * @property ?string $read_on
 * @property ?Carbon $checked_at
 * @property ?Carbon $off_at
 */
final class CountryTest extends Model
{
    use HasUuids;

    public const ?string UPDATED_AT = null;

    protected $table = 'country_tests';

    protected $fillable = ['country', 'title', 'names', 'source', 'made_by', 'by', 'checked_id', 'checked_by', 'expert', 'expert_is', 'read_on', 'checked_at', 'off_at', 'off_by'];

    /** @return Builder<self> */
    public static function inUse(string $country): Builder
    {
        return self::query()->where('country', $country)->whereNotNull('checked_at')->whereNull('off_at')->orderBy('title')->orderBy('id');
    }

    protected function casts(): array
    {
        return ['names' => 'array', 'created_at' => 'datetime', 'checked_at' => 'datetime', 'off_at' => 'datetime'];
    }
}
