<?php

declare(strict_types=1);

namespace App\Imaging;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A registered person has read the questions, exactly these words. Nobody can change it.
 *
 * @property string $id
 * @property string $mark
 * @property string $accepted_by
 * @property string $registration
 * @property Carbon $created_at
 */
final class ImageAccept extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['mark', 'accepted_by', 'registration'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
