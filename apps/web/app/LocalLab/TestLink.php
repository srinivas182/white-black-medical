<?php

declare(strict_types=1);

namespace App\LocalLab;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A test of one laboratory is this test of the country. Somebody has compared both handbooks.
 *
 * @property string $id
 * @property string $test_id
 * @property string $country_test_id
 * @property string $made_by
 * @property Carbon $created_at
 * @property ?Carbon $off_at
 */
final class TestLink extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['test_id', 'country_test_id', 'made_by', 'off_at', 'off_by'];

    /** @return Builder<self> */
    public static function now(): Builder
    {
        return self::query()->whereNull('off_at');
    }

    protected function casts(): array
    {
        return ['created_at' => 'datetime', 'off_at' => 'datetime'];
    }
}
