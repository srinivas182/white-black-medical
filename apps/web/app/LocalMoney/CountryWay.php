<?php

declare(strict_types=1);

namespace App\LocalMoney;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * How people pay in a country, besides cash, card and bank. We are not connected to it: people write down what came in.
 *
 * @property string $id
 * @property string $country
 * @property string $title
 * @property string $number_name
 * @property string $number_hint
 * @property string $code_name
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
final class CountryWay extends Model
{
    use HasUuids;

    public const ?string UPDATED_AT = null;

    protected $table = 'country_ways';

    protected $fillable = ['country', 'title', 'number_name', 'number_hint', 'code_name', 'source', 'made_by', 'by', 'checked_id', 'checked_by', 'expert', 'expert_is', 'read_on', 'checked_at', 'off_at', 'off_by'];

    /** @return Builder<self> */
    public static function inUse(string $country): Builder
    {
        return self::query()->where('country', $country)->whereNotNull('checked_at')->whereNull('off_at')->orderBy('title')->orderBy('id');
    }

    protected function casts(): array
    {
        return ['created_at' => 'datetime', 'checked_at' => 'datetime', 'off_at' => 'datetime'];
    }
}
