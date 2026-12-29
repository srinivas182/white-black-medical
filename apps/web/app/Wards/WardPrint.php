<?php

declare(strict_types=1);

namespace App\Wards;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Somebody printed the list of a ward: names of patients left the program.
 *
 * @property string $id
 * @property string $ward_id
 * @property int $people
 * @property string $way page or kept
 * @property Carbon $printed_at
 * @property string $made_by
 * @property string $key
 * @property Carbon $created_at
 */
final class WardPrint extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['ward_id', 'people', 'way', 'printed_at', 'made_by', 'key'];

    protected function casts(): array
    {
        return ['people' => 'integer', 'printed_at' => 'datetime'];
    }
}
