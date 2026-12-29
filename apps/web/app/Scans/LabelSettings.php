<?php

declare(strict_types=1);

namespace App\Scans;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;

/**
 * The size of an own label, as the printer of this hospital wants it.
 *
 * @property string $kind sheet or roll
 * @property int $width Millimetres
 * @property int $height
 * @property int $margin
 * @property string $code bars or square
 * @property string $made_by
 */
final class LabelSettings extends Model
{
    use BelongsToCentre;

    protected $table = 'label_settings';

    protected $fillable = ['kind', 'width', 'height', 'margin', 'code', 'made_by'];

    protected $primaryKey = 'centre_id';

    protected $keyType = 'string';

    public $incrementing = false;

    /** As before anybody chose something: labels to cut out, from a normal printer. */
    protected $attributes = ['kind' => 'sheet', 'width' => 70, 'height' => 36, 'margin' => 2, 'code' => 'bars'];

    protected function casts(): array
    {
        return ['width' => 'integer', 'height' => 'integer', 'margin' => 'integer'];
    }
}
