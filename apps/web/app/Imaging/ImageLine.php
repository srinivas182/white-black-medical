<?php

declare(strict_types=1);

namespace App\Imaging;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What happened with one order. Nobody can change a line.
 *
 * @property int $id
 * @property string $order_id
 * @property string $words
 * @property string $actor
 * @property Carbon $created_at
 */
final class ImageLine extends Model
{
    use BelongsToCentre;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['order_id', 'words', 'actor'];

    protected function casts(): array
    {
        return ['words' => LockedByCentre::class, 'actor' => LockedByCentre::class];
    }
}
