<?php

declare(strict_types=1);

namespace App\Country;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What somebody of HQ wrote down about one point of a country. Nobody can change it, only add the next one.
 *
 * @property int $id
 * @property string $country
 * @property string $item
 * @property string $kind said, checked or doubt
 * @property string $words
 * @property string $mark
 * @property string $person
 * @property string $source
 * @property ?string $on_day
 * @property string $by
 * @property Carbon $created_at
 */
final class CountryLine extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['country', 'item', 'kind', 'words', 'mark', 'person', 'source', 'on_day', 'by', 'hq_member_id'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
