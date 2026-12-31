<?php

declare(strict_types=1);

namespace App\Partners;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A company that brings centres. It sells our packages and nothing else, and it never sees a patient.
 *
 * @property string $id
 * @property string $name
 * @property string $town
 * @property string $country
 * @property string $code
 * @property Carbon $created_at
 * @property ?Carbon $off_at
 * @property ?string $off_by
 * @property ?string $off_why
 */
final class Partner extends Model
{
    use HasUuids;

    public const ?string UPDATED_AT = null;

    protected $table = 'partners';

    protected $fillable = ['name', 'town', 'country', 'code', 'made_id', 'off_at', 'off_by', 'off_why'];

    protected $attributes = ['off_at' => null, 'off_by' => null, 'off_why' => null];

    protected function casts(): array
    {
        return ['created_at' => 'datetime', 'off_at' => 'datetime'];
    }
}
