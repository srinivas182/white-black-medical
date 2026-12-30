<?php

declare(strict_types=1);

namespace App\LocalRules;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A paper that a country asks for. Written at HQ, read by somebody who works there. A change is a new paper.
 *
 * @phpstan-type Field array{key: string, label: string, kind: 'text'|'long'|'date'|'number'|'tick'|'choice', must: bool, options: list<string>}
 *
 * @property string $id
 * @property string $country
 * @property string $title
 * @property 'doctor'|'care' $who
 * @property string $source
 * @property list<Field> $fields
 * @property ?string $replaces_id
 * @property string $made_by
 * @property string $by
 * @property Carbon $created_at
 * @property ?string $checked_by
 * @property ?string $expert
 * @property ?string $expert_is
 * @property ?string $read_on
 * @property ?Carbon $checked_at
 * @property ?Carbon $off_at
 * @property ?string $off_by
 */
final class CountryForm extends Model
{
    use HasUuids;

    public const ?string UPDATED_AT = null;

    protected $table = 'country_forms';

    protected $fillable = ['country', 'title', 'who', 'source', 'fields', 'replaces_id', 'made_by', 'by', 'checked_id', 'checked_by', 'expert', 'expert_is', 'read_on', 'checked_at', 'off_at', 'off_by'];

    /** @return Builder<self> What a centre can use now */
    public static function inUse(string $country): Builder
    {
        return self::query()->where('country', $country)->whereNotNull('checked_at')->whereNull('off_at')->orderBy('title')->orderBy('id');
    }

    protected function casts(): array
    {
        return ['fields' => 'array', 'created_at' => 'datetime', 'checked_at' => 'datetime', 'off_at' => 'datetime'];
    }
}
