<?php

declare(strict_types=1);

namespace App\Partners;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What HQ and a partner have agreed. Never changed: a new one takes its place.
 *
 * @property string $id
 * @property string $partner_id
 * @property string $from_month
 * @property float $percent
 * @property int $once_cents
 * @property int $months
 * @property int $target
 * @property string $words
 * @property string $made_id
 * @property string $made_by
 * @property Carbon $created_at
 * @property ?string $second_id
 * @property ?string $second_by
 * @property ?Carbon $second_at
 * @property ?string $yes_by
 * @property ?Carbon $yes_at
 * @property ?Carbon $off_at
 * @property ?string $off_why
 */
final class PartnerTerm extends Model
{
    use HasUuids;

    public const ?string UPDATED_AT = null;

    protected $table = 'partner_terms';

    protected $fillable = ['partner_id', 'from_month', 'percent', 'once_cents', 'months', 'target', 'words', 'made_id', 'made_by', 'second_id', 'second_by', 'second_at', 'yes_by', 'yes_at', 'off_at', 'off_why'];

    protected $attributes = ['second_id' => null, 'second_by' => null, 'second_at' => null, 'yes_by' => null, 'yes_at' => null, 'off_at' => null, 'off_why' => null];

    /** @return 'hq'|'partner'|'yes'|'no' Who is next */
    public function state(): string
    {
        return match (true) {
            $this->yes_at !== null => 'yes', $this->off_at !== null => 'no', $this->second_id === null => 'hq', default => 'partner'
        };
    }

    protected function casts(): array
    {
        return ['from_month' => 'string', 'percent' => 'float', 'once_cents' => 'integer', 'months' => 'integer', 'target' => 'integer', 'created_at' => 'datetime', 'second_at' => 'datetime', 'yes_at' => 'datetime', 'off_at' => 'datetime'];
    }
}
