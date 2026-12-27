<?php

declare(strict_types=1);

namespace App\Imaging;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One time that a finding that cannot wait went to a person. Nobody can change it.
 *
 * @property int $id
 * @property string $order_id
 * @property string $staff_id
 * @property string $why
 * @property Carbon $created_at
 */
final class PictureHand extends Model
{
    use BelongsToCentre;

    public const ?string UPDATED_AT = null;

    protected $table = 'image_hands';

    protected $fillable = ['order_id', 'staff_id', 'why'];
}
