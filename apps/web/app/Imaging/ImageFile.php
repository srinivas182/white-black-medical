<?php

declare(strict_types=1);

namespace App\Imaging;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One picture. It lies locked on the private disk.
 *
 * @property string $id
 * @property string $order_id
 * @property string $kind photo or dicom
 * @property int $bytes
 * @property bool $shown
 * @property array<string, mixed> $about
 * @property string $added_by
 * @property ?Carbon $hidden_at
 * @property Carbon $created_at
 */
final class ImageFile extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['order_id', 'kind', 'bytes', 'shown', 'about', 'added_by', 'hidden_at'];

    protected function casts(): array
    {
        return ['bytes' => 'integer', 'shown' => 'boolean', 'about' => LockedByCentre::class, 'hidden_at' => 'datetime'];
    }

    /** @param  'picture'|'whole'  $what  What a browser shows, or the file of the machine as it came */
    public function path(string $what): string
    {
        return "images/{$this->getAttribute('centre_id')}/{$this->id}.{$what}";
    }
}
