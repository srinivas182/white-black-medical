<?php

declare(strict_types=1);

namespace App\Wards;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Somebody opened the page of the family, or typed a wrong code.
 *
 * @property int $id
 * @property string $relative_id
 * @property bool $fits
 * @property Carbon $created_at
 */
final class FamilyLook extends Model
{
    use BelongsToCentre;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['relative_id', 'fits'];

    protected function casts(): array
    {
        return ['fits' => 'boolean'];
    }
}
