<?php

declare(strict_types=1);

namespace App\Wards;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The size of a band, as the printer of this hospital wants it.
 *
 * @property string $kind sheet or roll
 * @property int $width Millimetres
 * @property int $length
 * @property int $margin
 * @property string $code bars or square
 * @property bool $turned
 * @property ?string $printer
 * @property ?Carbon $tested_at
 * @property ?string $tested_by
 * @property string $made_by
 */
final class BandSettings extends Model
{
    use BelongsToCentre;

    protected $fillable = ['kind', 'width', 'length', 'margin', 'code', 'turned', 'printer', 'tested_at', 'tested_by', 'made_by'];

    protected $primaryKey = 'centre_id';

    protected $keyType = 'string';

    public $incrementing = false;

    /** As before anybody chose something: a strip for a normal printer. */
    protected $attributes = ['kind' => 'sheet', 'width' => 25, 'length' => 250, 'margin' => 2, 'code' => 'bars', 'turned' => false, 'printer' => null, 'tested_at' => null, 'tested_by' => null];

    protected function casts(): array
    {
        return ['width' => 'integer', 'length' => 'integer', 'margin' => 'integer', 'turned' => 'boolean', 'tested_at' => 'datetime'];
    }
}
