<?php

declare(strict_types=1);

namespace App\Imaging;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A machine that makes pictures, with its hours.
 *
 * @property string $id
 * @property string $name
 * @property string $kind
 * @property string $place
 * @property string $dap_unit
 * @property string $from
 * @property string $until
 * @property string $licence
 * @property ?string $licence_until
 * @property bool $active
 * @property ?Carbon $created_at
 */
final class ImageMachine extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['name', 'kind', 'place', 'dap_unit', 'from', 'until', 'licence', 'licence_until', 'active'];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }
}
